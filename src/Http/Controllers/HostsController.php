<?php

namespace Opcodes\LogViewer\Http\Controllers;

use Illuminate\Http\Request;
use Opcodes\LogViewer\Facades\LogViewer;
use Opcodes\LogViewer\Http\Resources\LogViewerHostResource;

class HostsController
{
    public function index()
    {
        return LogViewerHostResource::collection(
            LogViewer::getHosts()
        );
    }

    public function download(Request $request, string $hostIdentifier)
    {
        $host = LogViewer::getHost($hostIdentifier);

        abort_if(is_null($host) || ! $host->isRemote(), 404);

        // Ask the remote for a fresh signed URL, so it is generated for the remote's own address.
        $signedUrl = $host->httpClient()
            ->acceptJson()
            ->get($host->host.$request->query('path').'/request')
            ->throw()
            ->json('url');

        $response = $host->httpClient()
            ->withOptions(['stream' => true])
            ->get($signedUrl)
            ->throw();

        $body = $response->toPsrResponse()->getBody();

        return response()->stream(function () use ($body) {
            while (! $body->eof()) {
                echo $body->read(1024 * 1024);
            }
        }, 200, array_filter([
            'Content-Type' => $response->header('Content-Type'),
            'Content-Disposition' => $response->header('Content-Disposition'),
            'Content-Length' => $response->header('Content-Length'),
        ]));
    }
}
