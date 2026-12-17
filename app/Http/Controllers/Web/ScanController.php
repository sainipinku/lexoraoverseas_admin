<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Inventory\ScanLookupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScanController extends Controller
{
    public function lookup(Request $request, ScanLookupService $lookup): JsonResponse
    {
        $query = (string) $request->query('q', '');
        $result = $lookup->resolve($query, $request->user());

        return response()->json($result, $result['type'] === 'not_found' ? 404 : 200);
    }
}
