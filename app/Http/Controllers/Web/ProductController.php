<?php

namespace App\Http\Controllers\Web;

use App\Enums\PermissionKey;
use App\Enums\ProductStage;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\House;
use App\Models\ImportBatch;
use App\Models\Product;
use App\Models\ProductComponent;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
use App\Services\Masters\ProductHierarchyValidator;
use App\Support\SqlSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request, PermissionService $permissions): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $stage = $request->query('stage');
        $selectedHouseId = $request->session()->get('selected_house_id');
        $houseInt = $selectedHouseId ? (int) $selectedHouseId : null;

        $products = Product::query()
            ->with(['variants.colours'])
            ->withCount('components')
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                SqlSearch::applyLike($sub, 'name', $search);
                SqlSearch::applyOrLike($sub, 'code', $search);
                SqlSearch::applyOrLike($sub, 'agreed_identifier', $search);
                $sub->orWhereHas('variants.colours', fn ($cq) => SqlSearch::applyLike($cq, 'sku_code', $search));
            }))
            ->when($stage, fn ($q) => $q->where('product_stage', $stage))
            ->when($status === 'deleted', fn ($q) => $q->onlyTrashed())
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('code')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Product $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'agreed_identifier' => $p->agreed_identifier,
                'name' => $p->name,
                'product_stage' => $p->product_stage?->value ?? ProductStage::RawMaterial->value,
                'product_stage_label' => $p->product_stage?->label() ?? 'Raw Material',
                'counting_unit' => $p->counting_unit,
                'cost_rate' => number_format((float) $p->cost_rate, 2, '.', ''),
                'variants_count' => $p->variants->count(),
                'colours_count' => $p->variants->flatMap->colours->unique(fn ($c) => strtolower($c->name))->count(),
                'components_count' => $p->components_count,
                'is_active' => $p->is_active,
                'is_deleted' => $p->trashed(),
            ]);

        $lastImport = ImportBatch::query()->where('status', 'completed')->latest('completed_at')->first();

        return Inertia::render('Masters/Products', [
            'products' => $products,
            'deletedCount' => Product::onlyTrashed()->count(),
            'lastImport' => $lastImport ? [
                'date_label' => $lastImport->completed_at?->format('d M Y, g:i A'),
                'new_count' => $lastImport->new_count,
                'update_count' => $lastImport->update_count,
            ] : null,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'stage' => $stage,
            ],
            'stageOptions' => array_map(fn (ProductStage $s) => ['value' => $s->value, 'label' => $s->label()], ProductStage::cases()),
            'importOptions' => [
                'houses' => House::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
                'departments' => Department::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            ],
            'canManage' => $permissions->hasEffectivePermission($request->user(), PermissionKey::ManageProducts, $houseInt),
            'canImport' => $permissions->hasEffectivePermission($request->user(), PermissionKey::ImportExcel, $houseInt),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Masters/EditProduct', [
            'product' => null,
            ...$this->formMetadata(),
        ]);
    }

    public function edit(Product $product): Response
    {
        $product->load(['variants.colours', 'components.componentProduct', 'components.componentVariant', 'components.componentColour']);

        return Inertia::render('Masters/EditProduct', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'code' => $product->code,
                'agreed_identifier' => $product->agreed_identifier,
                'product_stage' => $product->product_stage?->value ?? ProductStage::RawMaterial->value,
                'counting_unit' => $product->counting_unit,
                'cost_rate' => number_format((float) $product->cost_rate, 2, '.', ''),
                'is_active' => $product->is_active,
                'variants' => $product->variants->map(fn (ProductVariant $v) => [
                    'id' => $v->id,
                    'name' => $v->name,
                    'colours' => $v->colours->map(fn (ProductVariantColour $c) => [
                        'id' => $c->id,
                        'name' => $c->name,
                        'sku_code' => $c->sku_code,
                        'cost_rate' => $c->cost_rate !== null ? number_format((float) $c->cost_rate, 2, '.', '') : '',
                    ])->values()->all(),
                ])->values()->all(),
                'components' => $product->components->map(fn (ProductComponent $c) => [
                    'id' => $c->id,
                    'component_product_id' => $c->component_product_id,
                    'component_variant_id' => $c->component_variant_id,
                    'component_colour_id' => $c->component_colour_id,
                    'required_qty' => (float) $c->required_qty,
                    'required_weight' => (float) $c->required_weight,
                    'wastage_percent' => (float) $c->wastage_percent,
                    'notes' => $c->notes,
                ])->values()->all(),
            ],
            ...$this->formMetadata($product->id),
        ]);
    }

    public function store(
        Request $request,
        AuditLogger $audit,
        StockDeskCacheService $cache,
        ProductHierarchyValidator $hierarchy,
    ): RedirectResponse {
        $validated = $this->validateProduct($request);
        if ($bomErrors = $this->validateComponents($validated['components'] ?? [], null, $hierarchy)) {
            return back()->withErrors($bomErrors);
        }

        $product = DB::transaction(function () use ($validated, $request, $audit): Product {
            $agreed = isset($validated['agreed_identifier']) && trim((string) $validated['agreed_identifier']) !== ''
                ? strtoupper(trim((string) $validated['agreed_identifier']))
                : null;
            $code = isset($validated['code']) && trim((string) $validated['code']) !== ''
                ? strtoupper(trim((string) $validated['code']))
                : $this->generateNextProductCode();

            $product = Product::query()->create([
                'code' => $code,
                'agreed_identifier' => $agreed,
                'name' => trim($validated['name']),
                'product_stage' => $validated['product_stage'] ?? ProductStage::RawMaterial->value,
                'counting_unit' => trim($validated['counting_unit']),
                'cost_rate' => round((float) ($validated['cost_rate'] ?? 0), 2),
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);

            $this->syncVariants($product, $validated['variants'] ?? []);
            $this->syncComponents($product, $validated['components'] ?? []);

            $audit->log(
                actor: $request->user(),
                action: 'created_product',
                recordType: 'product',
                recordId: $product->id,
                recordLabel: $product->code,
                summary: sprintf('%s created product %s (%s)', $request->user()->name, $product->name, $product->code),
                beforeValues: null,
                afterValues: [
                    'code' => $product->code,
                    'name' => $product->name,
                    'product_stage' => $product->product_stage?->value,
                    'cost_rate' => (string) $product->cost_rate,
                ],
            );

            return $product;
        });

        $cache->invalidate('masters');

        return $this->routeWithSuccess('masters.products.index', [], 'products.created', ['name' => $product->name]);
    }

    public function update(
        Request $request,
        Product $product,
        AuditLogger $audit,
        StockDeskCacheService $cache,
        ProductHierarchyValidator $hierarchy,
    ): RedirectResponse {
        $validated = $this->validateProduct($request, $product->id);
        if ($bomErrors = $this->validateComponents($validated['components'] ?? [], $product->id, $hierarchy)) {
            return back()->withErrors($bomErrors);
        }

        DB::transaction(function () use ($validated, $product, $request, $audit): void {
            $before = [
                'name' => $product->name,
                'code' => $product->code,
                'product_stage' => $product->product_stage?->value,
                'cost_rate' => (string) $product->cost_rate,
                'is_active' => $product->is_active,
            ];

            $agreed = isset($validated['agreed_identifier']) && trim((string) $validated['agreed_identifier']) !== ''
                ? strtoupper(trim((string) $validated['agreed_identifier']))
                : $product->agreed_identifier;
            $code = isset($validated['code']) && trim((string) $validated['code']) !== ''
                ? strtoupper(trim((string) $validated['code']))
                : $product->code;

            $product->update([
                'code' => $code,
                'agreed_identifier' => $agreed,
                'name' => trim($validated['name']),
                'product_stage' => $validated['product_stage'] ?? ProductStage::RawMaterial->value,
                'counting_unit' => trim($validated['counting_unit']),
                'cost_rate' => round((float) ($validated['cost_rate'] ?? 0), 2),
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);

            $this->syncVariants($product, $validated['variants'] ?? []);
            $this->syncComponents($product, $validated['components'] ?? []);

            $audit->log(
                actor: $request->user(),
                action: 'updated_product',
                recordType: 'product',
                recordId: $product->id,
                recordLabel: $product->code,
                summary: sprintf('%s updated product %s (%s)', $request->user()->name, $product->name, $product->code),
                beforeValues: $before,
                afterValues: [
                    'name' => $product->name,
                    'code' => $product->code,
                    'product_stage' => $product->product_stage?->value,
                    'cost_rate' => (string) $product->cost_rate,
                    'is_active' => $product->is_active,
                ],
            );
        });

        $cache->invalidate('masters');

        return $this->routeWithSuccess('masters.products.index', [], 'products.updated', ['name' => $product->name]);
    }

    public function toggleStatus(Request $request, Product $product, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['nullable', 'boolean'],
        ]);

        $nextActive = array_key_exists('is_active', $validated) && $validated['is_active'] !== null
            ? (bool) $validated['is_active']
            : ! $product->is_active;

        $before = ['is_active' => $product->is_active];
        $product->update(['is_active' => $nextActive]);

        $verb = $nextActive ? 'activated' : 'deactivated';
        $audit->log(
            actor: $request->user(),
            action: $nextActive ? 'activated_product' : 'deactivated_product',
            recordType: 'product',
            recordId: $product->id,
            recordLabel: $product->code,
            summary: sprintf('%s %s product %s (%s)', $request->user()->name, $verb, $product->name, $product->code),
            beforeValues: $before,
            afterValues: ['is_active' => $nextActive],
        );

        $cache->invalidate('masters');

        return $this->backWithSuccess('products.toggled', ['name' => $product->name, 'verb' => $verb]);
    }

    public function destroy(Request $request, Product $product, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $product->delete();

        $audit->log(
            actor: $request->user(),
            action: 'deleted_product',
            recordType: 'product',
            recordId: $product->id,
            recordLabel: $product->code,
            summary: sprintf('%s soft-deleted product %s (%s)', $request->user()->name, $product->name, $product->code),
        );

        $cache->invalidate('masters');

        return $this->backWithSuccess('products.soft_deleted', ['name' => $product->name]);
    }

    public function restore(Request $request, Product $product, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        if (! $product->trashed()) {
            return $this->backWithSuccess('products.already_active', ['name' => $product->name]);
        }

        $product->restore();

        $audit->log(
            actor: $request->user(),
            action: 'restored_product',
            recordType: 'product',
            recordId: $product->id,
            recordLabel: $product->code,
            summary: sprintf('%s restored product %s (%s)', $request->user()->name, $product->name, $product->code),
        );

        $cache->invalidate('masters');

        return $this->backWithSuccess('products.restored', ['name' => $product->name]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formMetadata(?int $excludeProductId = null): array
    {
        return [
            'stageOptions' => array_map(fn (ProductStage $s) => ['value' => $s->value, 'label' => $s->label()], ProductStage::cases()),
            'availableProducts' => Product::query()
                ->where('is_active', true)
                ->when($excludeProductId, fn ($q) => $q->where('id', '!=', $excludeProductId))
                ->with(['variants' => fn ($vq) => $vq->where('is_active', true)->with(['colours' => fn ($cq) => $cq->where('is_active', true)])])
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'product_stage', 'counting_unit']),
        ];
    }

    private function generateNextProductCode(): string
    {
        $maxNum = 100;
        foreach (Product::withTrashed()->pluck('code') as $existingCode) {
            if (preg_match('/^P-(\d+)$/i', (string) $existingCode, $matches)) {
                $maxNum = max($maxNum, (int) $matches[1]);
            }
        }

        $seq = $maxNum + 1;
        while (Product::withTrashed()->where('code', 'P-'.$seq)->exists()) {
            $seq++;
        }

        return 'P-'.$seq;
    }

    private function validateProduct(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:48', Rule::unique('products', 'code')->ignore($ignoreId)],
            'agreed_identifier' => ['nullable', 'string', 'max:64', Rule::unique('products', 'agreed_identifier')->ignore($ignoreId)],
            'product_stage' => ['nullable', Rule::enum(ProductStage::class)],
            'counting_unit' => ['required', 'string', 'max:24'],
            'cost_rate' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
            'variants' => ['array'],
            'variants.*.name' => ['required', 'string', 'max:80'],
            'variants.*.colours' => ['array'],
            'components' => ['array'],
            'components.*.component_product_id' => ['required', 'integer', 'exists:products,id'],
            'components.*.component_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'components.*.component_colour_id' => ['nullable', 'integer', 'exists:product_variant_colours,id'],
            'components.*.required_qty' => ['nullable', 'numeric', 'min:0'],
            'components.*.required_weight' => ['nullable', 'numeric', 'min:0'],
            'components.*.wastage_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'components.*.notes' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function validateComponents(array $components, ?int $selfProductId, ProductHierarchyValidator $hierarchy): array
    {
        foreach ($components as $idx => $comp) {
            $compProductId = (int) $comp['component_product_id'];
            if ($selfProductId !== null && $compProductId === $selfProductId) {
                return ["components.{$idx}.component_product_id" => 'A product cannot list itself as a component.'];
            }

            $variantId = isset($comp['component_variant_id']) && $comp['component_variant_id'] !== '' ? (int) $comp['component_variant_id'] : null;
            $colourId = isset($comp['component_colour_id']) && $comp['component_colour_id'] !== '' ? (int) $comp['component_colour_id'] : null;

            if ($variantId !== null && $colourId !== null) {
                $errors = $hierarchy->validate($compProductId, $variantId, $colourId);
                if (! empty($errors)) {
                    return ["components.{$idx}" => (string) reset($errors)];
                }
            }
        }

        return [];
    }

    private function syncVariants(Product $product, array $variantsPayload): void
    {
        $keptVariantIds = [];
        foreach ($variantsPayload as $vData) {
            $variant = ProductVariant::query()->updateOrCreate(
                ['product_id' => $product->id, 'name' => trim((string) $vData['name'])],
                ['is_active' => true]
            );
            $keptVariantIds[] = $variant->id;

            $keptColourIds = [];
            foreach ($vData['colours'] ?? [] as $colourEntry) {
                $isArray = is_array($colourEntry);
                $cleanColour = trim((string) ($isArray ? ($colourEntry['name'] ?? '') : $colourEntry));
                if ($cleanColour === '') {
                    continue;
                }

                $sku = $isArray && ! empty($colourEntry['sku_code']) ? strtoupper(trim((string) $colourEntry['sku_code'])) : null;
                $rate = $isArray && isset($colourEntry['cost_rate']) && $colourEntry['cost_rate'] !== ''
                    ? round((float) $colourEntry['cost_rate'], 2)
                    : null;

                $colour = ProductVariantColour::query()->updateOrCreate(
                    ['product_variant_id' => $variant->id, 'name' => $cleanColour],
                    [
                        'is_active' => true,
                        'sku_code' => $sku,
                        'cost_rate' => $rate,
                    ]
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

    private function syncComponents(Product $product, array $componentsPayload): void
    {
        $product->components()->delete();

        foreach ($componentsPayload as $comp) {
            ProductComponent::query()->create([
                'parent_product_id' => $product->id,
                'component_product_id' => (int) $comp['component_product_id'],
                'component_variant_id' => ! empty($comp['component_variant_id']) ? (int) $comp['component_variant_id'] : null,
                'component_colour_id' => ! empty($comp['component_colour_id']) ? (int) $comp['component_colour_id'] : null,
                'required_qty' => round((float) ($comp['required_qty'] ?? 0), 3),
                'required_weight' => round((float) ($comp['required_weight'] ?? 0), 3),
                'wastage_percent' => round((float) ($comp['wastage_percent'] ?? 0), 2),
                'notes' => isset($comp['notes']) ? trim((string) $comp['notes']) ?: null : null,
            ]);
        }
    }
}
