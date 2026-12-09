<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Masters\ProductExcelImportService;
use App\Support\AppMessage;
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
            'batch' => $batch ? [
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
            ] : null,
        ]);
    }

    public function upload(Request $request, ProductExcelImportService $service): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
        ]);

        try {
            $batch = $service->upload($request->file('file'), $request->user());
        } catch (InvalidArgumentException $e) {
            return $this->backWithError($e->getMessage(), [], 'file');
        }

        return $this->routeWithSuccess(
            'masters.products.import.show',
            ['batch' => $batch->id],
            'product_import.uploaded',
            ['filename' => $batch->filename, 'count' => $batch->total_rows]
        );
    }

    public function preview(Request $request, ImportBatch $batch, ProductExcelImportService $service): RedirectResponse
    {
        $this->authorizeBatchAccess($request->user(), $batch);

        $validated = $request->validate([
            'mapping' => ['required', 'array'],
            'mapping.code' => ['required', 'string'],
            'mapping.name' => ['required', 'string'],
            'mapping.variant' => ['required', 'string'],
            'mapping.colour' => ['required', 'string'],
            'mapping.unit' => ['nullable', 'string'],
        ]);

        $batch = $service->preview($batch, $validated['mapping']);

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

    public function confirm(Request $request, ImportBatch $batch, ProductExcelImportService $service): RedirectResponse
    {
        $this->authorizeBatchAccess($request->user(), $batch);

        $service->confirm($batch, $request->user());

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
}
