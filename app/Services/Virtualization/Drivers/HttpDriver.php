<?php

namespace App\Services\Virtualization\Drivers;

use App\Models\VpsNode;
use App\Services\Virtualization\VirtualizationException;
use App\Services\Virtualization\VpsDriverInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Shared HTTP plumbing: base URL, TLS verification per node, timeouts and readable errors. */
abstract class HttpDriver implements VpsDriverInterface
{
    /** Seconds one call may take; building a server gets more (VpsManager::provision). */
    protected int $timeout = 25;

    public function __construct(protected readonly VpsNode $node) {}

    public function patient(int $seconds): static
    {
        $this->timeout = $seconds;

        return $this;
    }

    protected function http(): PendingRequest
    {
        return Http::baseUrl($this->node->baseUrl())
            ->timeout($this->timeout)->connectTimeout(8)->acceptJson()
            ->withOptions(['verify' => $this->node->verify_tls]);
    }

    /** Runs a request and turns transport errors and HTTP failures into VirtualizationException. */
    protected function send(callable $request, string $what): Response
    {
        try {
            $response = $request($this->http());
        } catch (Throwable $e) {
            throw new VirtualizationException("Could not reach {$this->node->hostname} ({$what}): ".\App\Support\ErrorText::of($e));
        }
        if (! $response->successful()) {
            throw new VirtualizationException("{$this->node->driverLabel()} answered HTTP {$response->status()} to {$what}.");
        }

        return $response;
    }

    public function supports(string $feature): bool
    {
        return true;
    }
}
