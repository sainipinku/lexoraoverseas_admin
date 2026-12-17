<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\House;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Masters\ProductExcelImportService;
use App\Support\AppMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class ProductImportController extends Controller
{
    public function show(Request $request): Response
    {
        $batchId = $request->query('batch');
        $batch = $batchId ? ImportBatch::query()->find($batchId) : null;
        if ($batch) {
            $this->authorizeBatchAccess($request->user(), $batch);
        }

        return Inertia::render('Masters/ImportExcel', [
            'batch' => $batch ? $this->serializeBatch($batch) : null,
            'houses' => House::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'departments' => Department::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
        ]);
    }

    public function upload(Request $request, ProductExcelImportService $service): RedirectResponse|JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
        ]);

        try {
            $batch = $service->upload($request->file('file'), $request->user());
        } catch (InvalidArgumentException $e) {
            if ($this->wantsModalJson($request)) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => ['file' => [$e->getMessage()]],
                ], 422);
            }

            return $this->backWithError($e->getMessage(), [], 'file');
        }

        if ($this->wantsModalJson($request)) {
            return response()->json([
                'batch' => $this->serializeBatch($batch),
                'message' => AppMessage::get('product_import.uploaded', [
                    'filename' => $batch->filename,
                    'count' => $batch->total_rows,
                ]),
            ]);
        }

        return $this->routeWithSuccess(
            'masters.products.import.show',
            ['batch' => $batch->id],
            'product_import.uploaded',
            ['filename' => $batch->filename, 'count' => $batch->total_rows]
        );
    }

    public function preview(Request $request, ImportBatch $batch, ProductExcelImportService $service): RedirectResponse|JsonResponse
    {
        $this->authorizeBatchAccess($request->user(), $batch);

        $validated = $request->validate([
            'mapping' => ['required', 'array'],
            'mapping.code' => ['required', 'string'],
            'mapping.name' => ['required', 'string'],
            'mapping.variant' => ['required', 'string'],
            'mapping.colour' => ['required', 'string'],
            'mapping.unit' => ['nullable', 'string'],
            'mapping.product_stage' => ['nullable', 'string'],
            'mapping.agreed_identifier' => ['nullable', 'string'],
            'mapping.sku_code' => ['nullable', 'string'],
            'mapping.cost_rate' => ['nullable', 'string'],
            'mapping.opening_qty' => ['nullable', 'string'],
            'mapping.opening_weight' => ['nullable', 'string'],
            'mapping.opening_house' => ['nullable', 'string'],
            'mapping.opening_department' => ['nullable', 'string'],
            'mapping.opening_location' => ['nullable', 'string'],
            'mapping.default_house_id' => ['nullable', 'integer', 'exists:houses,id'],
        ]);

        $batch = $service->preview($batch, $validated['mapping']);

        if ($this->wantsModalJson($request)) {
            return response()->json([
                'batch' => $this->serializeBatch($batch),
                'message' => AppMessage::get('product_import.previewed', [
                    'valid' => $batch->new_count + $batch->update_count,
                    'problems' => $batch->problem_count,
                ]),
            ]);
        }

        return $this->routeWithSuccess(
            'masters.products.import.show',
            ['batch' => $batch->id],
            'product_import.previewed',
            [
                'valid' => $batch->new_count + $batch->update_count,
                'problems' => $batch->problem_count,
            ]
        );
    }

    public function confirm(Request $request, ImportBatch $batch, ProductExcelImportService $service): RedirectResponse|JsonResponse
    {
        $this->authorizeBatchAccess($request->user(), $batch);

        $service->confirm($batch, $request->user());

        if ($this->wantsModalJson($request)) {
            return response()->json([
                'batch' => $this->serializeBatch($batch->fresh() ?? $batch),
                'message' => AppMessage::get('product_import.confirmed'),
            ]);
        }

        return $this->routeWithSuccess(
            'masters.products.import.show',
            ['batch' => $batch->id],
            'product_import.confirmed'
        );
    }

    public function downloadErrors(Request $request, ImportBatch $batch, ProductExcelImportService $service): HttpResponse
    {
        $this->authorizeBatchAccess($request->user(), $batch);

        $binary = $service->buildErrorSheetBinary($batch);

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="import-errors-batch-'.$batch->id.'.xlsx"',
        ]);
    }

    private function authorizeBatchAccess(User $user, ImportBatch $batch): void
    {
        if (! $user->isSuperAdmin() && $batch->uploaded_by !== $user->id) {
            abort(403, AppMessage::get('product_import.unauthorized_batch'));
        }
    }

    private function wantsModalJson(Request $request): bool
    {
        return $request->expectsJson() && ! $request->header('X-Inertia');
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeBatch(ImportBatch $batch): array
    {
        return [
            'id' => $batch->id,
            'filename' => $batch->filename,
            'status' => $batch->status,
            'headers' => $batch->headers ?? [],
            'column_mapping' => $batch->column_mapping ?? [],
            'total_rows' => $batch->total_rows,
            'new_count' => $batch->new_count,
            'update_count' => $batch->update_count,
            'problem_count' => $batch->problem_count,
            'preview_rows' => $batch->preview_payload ?? [],
        ];
    }
}
