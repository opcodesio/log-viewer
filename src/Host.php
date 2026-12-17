<?php

namespace Opcodes\LogViewer;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Opcodes\LogViewer\Utils\Utils;

class Host
{
    public bool $is_remote;

    public function __construct(
        public ?string $identifier,
        public string $name,
        public ?string $host = null,
        public ?array $headers = null,
        public ?array $auth = null,
        public ?bool $verifyServerCertificate = true,
    ) {
        $this->is_remote = $this->isRemote();
    }

    public static function fromConfig(string|int $identifier, array $config = []): self
    {
        return new static(
            is_string($identifier) ? $identifier : Utils::shortMd5($config['host']),
            $config['name'] ?? (is_string($identifier) ? $identifier : $config['host']),
            $config['host'] ?? null,
            $config['headers'] ?? [],
            $config['auth'] ?? [],
            $config['verify_server_certificate'] ?? true,
        );
    }

    public function isRemote(): bool
    {
        return ! is_null($this->host);
    }

    /**
     * An HTTP client for this host, with its configured headers, auth and certificate verification.
     */
    public function httpClient(): PendingRequest
    {
        $request = Http::withHeaders($this->headers ?? []);

        if ($this->auth && isset($this->auth['token'])) {
            $request = $request->withToken($this->auth['token']);
        } elseif ($this->auth && isset($this->auth['username']) && isset($this->auth['password'])) {
            $request = $request->withBasicAuth($this->auth['username'], $this->auth['password']);
        } elseif ($this->auth && isset($this->auth['digest'])) {
            $request = $request->withDigestAuth($this->auth['username'], $this->auth['password']);
        }

        if (! $this->verifyServerCertificate) {
            $request = $request->withoutVerifying();
        }

        return $request;
    }
}
