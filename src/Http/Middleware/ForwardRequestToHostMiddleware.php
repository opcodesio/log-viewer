<?php

namespace Opcodes\LogViewer\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Opcodes\LogViewer\Facades\LogViewer;

class ForwardRequestToHostMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $query = $request->query();
        $hostIdentifier = $query['host'] ?? '';
        unset($query['host']);
        $host = LogViewer::getHost($hostIdentifier);

        if ($host) {
            $actionPath = Str::replaceFirst(config('log-viewer.route_path'), '', $request->path());
            $url = $host->host.$actionPath.(! empty($query) ? '?'.http_build_query($query) : '');

            $response = $host->httpClient()
                ->withHeaders([
                    'X-Forwarded-Host' => $request->getHost(),
                    'X-Forwarded-Port' => $request->getPort(),
                    'X-Forwarded-Proto' => $request->getScheme(),
                ])
                ->acceptJson()
                ->send($request->method(), $url);

            // The browser cannot reach the remote's signed URL with the host's auth, so hand it a local one to proxy through.
            if ($response->successful() && $request->routeIs('log-viewer.files.request-download', 'log-viewer.folders.request-download')) {
                return response()->json([
                    'url' => URL::temporarySignedRoute('log-viewer.hosts.download', now()->addMinute(), [
                        'hostIdentifier' => $host->identifier,
                        'path' => Str::beforeLast($actionPath, '/request'),
                    ]),
                ]);
            }

            return response(
                $response->body(),
                $response->status(),
                [
                    'Content-Type' => $response->header('Content-Type'),
                ]
            );
        }

        return $next($request);
    }
}
