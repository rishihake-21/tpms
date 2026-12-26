<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterListImportRequest;
use App\Services\MasterListImporter;
use App\Services\UploadScanner;
use Illuminate\Http\JsonResponse;

class MasterListController extends Controller
{
    /** TPO and System Admin may import the roster. It carries no marks, documents or placement data. */
    public function import(MasterListImportRequest $request, MasterListImporter $importer, UploadScanner $scanner): JsonResponse
    {
        $scanner->check($request->file('file'), 'file');
        $summary = $importer->import($request->file('file')->getRealPath(), $request->input('batch'));

        return response()->json($summary, 201);
    }
}
