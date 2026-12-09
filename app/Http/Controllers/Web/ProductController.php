<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ImportBatch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Services\Audit\AuditLogger;
use App\Services\Cache\StockDeskCacheService;
use App\Support\SqlSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');

        $products = Product::query()
            ->with(['variants.colours'])
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                SqlSearch::applyLike($sub, 'name', $search);
                SqlSearch::applyOrLike($sub, 'code', $search);
            }))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('code')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Product $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'counting_unit' => $p->counting_unit,
                'variants_count' => $p->variants->count(),
                'colours_count' => $p->variants->flatMap->colours->unique(fn ($c) => strtolower($c->name))->count(),
                'is_active' => $p->is_active,
            ]);

        $lastImport = ImportBatch::query()->where('status', 'completed')->latest('completed_at')->first();

        return Inertia::render('Masters/Products', [
            'products' => $products,
            'lastImport' => $lastImport ? [
                'date_label' => $lastImport->completed_at?->format('d M Y, g:i A'),
                'new_count' => $lastImport->new_count,
                'update_count' => $lastImport->update_count,
            ] : null,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Masters/EditProduct', [
            'product' => null,
        ]);
    }

    public function edit(Product $product): Response
    {
        $product->load('variants.colours');

        return Inertia::render('Masters/EditProduct', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'code' => $product->code,
                'counting_unit' => $product->counting_unit,
                'is_active' => $product->is_active,
                'variants' => $product->variants->map(fn (ProductVariant $v) => [
                    'id' => $v->id,
                    'name' => $v->name,
                    'colours' => $v->colours->pluck('name')->values()->all(),
                ])->values()->all(),
            ],
        ]);
    }

    public function store(Request $request, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $this->validateProduct($request);

        $product = DB::transaction(function () use ($validated, $request, $audit): Product {
            $product = Product::query()->create([
                'code' => strtoupper(trim($validated['code'])),
                'name' => trim($validated['name']),
                'counting_unit' => trim($validated['counting_unit']),
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);

            $this->syncVariants($product, $validated['variants'] ?? []);

            $audit->log(
                actor: $request->user(),
                action: 'created_product',
                recordType: 'product',
                recordId: $product->id,
                recordLabel: $product->code,
                summary: sprintf('%s created product %s (%s)', $request->user()->name, $product->name, $product->code),
                beforeValues: null,
                afterValues: ['code' => $product->code, 'name' => $product->name],
            );

            return $product;
        });

        $cache->invalidate('masters');

        return $this->routeWithSuccess('masters.products.index', [], 'products.created', ['name' => $product->name]);
    }

    public function update(Request $request, Product $product, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $this->validateProduct($request, $product->id);

        DB::transaction(function () use ($validated, $product, $request, $audit): void {
            $before = ['name' => $product->name, 'code' => $product->code, 'is_active' => $product->is_active];

            $product->update([
                'code' => strtoupper(trim($validated['code'])),
                'name' => trim($validated['name']),
                'counting_unit' => trim($validated['counting_unit']),
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);

            $this->syncVariants($product, $validated['variants'] ?? []);

            $audit->log(
                actor: $request->user(),
                action: 'updated_product',
                recordType: 'product',
                recordId: $product->id,
                recordLabel: $product->code,
                summary: sprintf('%s updated product %s (%s)', $request->user()->name, $product->name, $product->code),
                beforeValues: $before,
                afterValues: ['name' => $product->name, 'code' => $product->code, 'is_active' => $product->is_active],
            );
        });

        $cache->invalidate('masters');

        return $this->routeWithSuccess('masters.products.index', [], 'products.updated', ['name' => $product->name]);
    }

    private function validateProduct(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:48', 'unique:products,code'.($ignoreId ? ",{$ignoreId}" : '')],
            'counting_unit' => ['required', 'string', 'max:24'],
            'is_active' => ['boolean'],
            'variants' => ['array'],
            'variants.*.name' => ['required', 'string', 'max:80'],
            'variants.*.colours' => ['array'],
            'variants.*.colours.*' => ['required', 'string', 'max:64'],
        ]);
    }

    private function syncVariants(Product $product, array $variantsPayload): void
    {
        $keptVariantIds = [];
        foreach ($variantsPayload as $vData) {
            $variant = ProductVariant::query()->updateOrCreate(
                ['product_id' => $product->id, 'name' => trim($vData['name'])],
                ['is_active' => true]
            );
            $keptVariantIds[] = $variant->id;

            $keptColourIds = [];
            foreach ($vData['colours'] ?? [] as $colourName) {
                $cleanColour = trim((string) $colourName);
                if ($cleanColour === '') {
                    continue;
                }
                $colour = ProductVariantColour::query()->updateOrCreate(
                    ['product_variant_id' => $variant->id, 'name' => $cleanColour],
                    ['is_active' => true]
                );
                $keptColourIds[] = $colour->id;
            }

            if (! empty($keptColourIds)) {
                ProductVariantColour::query()
                    ->where('product_variant_id', $variant->id)
                    ->whereNotIn('id', $keptColourIds)
                    ->update(['is_active' => false]);
            }
        }

        if (! empty($keptVariantIds)) {
            ProductVariant::query()
                ->where('product_id', $product->id)
                ->whereNotIn('id', $keptVariantIds)
                ->update(['is_active' => false]);
        }
    }
}
