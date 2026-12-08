<?php

namespace App\Http\Controllers;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

class DocumentController extends Controller
{
    /**
     * Download or view private document through policy check
     */
    public function show(Request $request, Document $document): Response
    {
        Gate::authorize('view', $document);

        if (! Storage::disk('local')->exists($document->path)) {
            abort(404, 'Berkas dokumen tidak ditemukan di server.');
        }

        $disposition = HeaderUtils::makeDisposition(
            $request->boolean('download') ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE,
            $document->original_name ?: 'document',
            'document'
        );

        $headers = [
            'Content-Type' => $document->mime ?: 'application/octet-stream',
            'Content-Disposition' => $disposition,
        ];

        return response()->file(Storage::disk('local')->path($document->path), $headers);
    }
}
