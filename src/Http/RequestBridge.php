<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Http;

use Rovexo\CbxCore\Framework\Http\Request;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request as HttpFoundationRequest;

/**
 * Makes CBX's request from one of Symfony's HttpFoundation. It needs nothing else of a framework, so that every
 * host whose request is such an object can use it (Laravel's extends it).
 *
 * The values are what the visitor sent. Symfony leaves them as they came; a framework that trims texts or empties
 * cookies it did not write (Laravel's middleware) has to hand over its request before that happens.
 */
class RequestBridge
{
    /**
     * @param array<string, string> $route What the address means, in the words of CBX (option, view, controller, task ...).
     *                                     It goes in front of the query, as a host's router would have put it there.
     */
    public function toCbx(HttpFoundationRequest $request, array $route = []): Request
    {
        return new Request(
            $route + $request->query->all(),
            $request->request->all(),
            $this->getServerValues($request),
            $request->cookies->all(),
            $this->getFiles($request->files->all()),
        );
    }

    /**
     * The server's values as CBX reads them. The visitor's address is the one Symfony has worked out: behind a load
     * balancer the application names its proxies once (framework.trusted_proxies), and CBX's limits, logs and the
     * country by address then count the visitor and not the proxy. CBX's own list of proxies (Settings) stays for
     * a shop that has not told Symfony.
     *
     * @return array<string, mixed>
     */
    protected function getServerValues(HttpFoundationRequest $request): array
    {
        $server = $request->server->all();
        $address = $request->getClientIp();

        if ($address !== null && $address !== '') {
            $server['REMOTE_ADDR'] = $address;
        }

        return $server;
    }

    /**
     * Uploaded files in the shape of PHP's `$_FILES`, which CBX reads: for a field with several files the five
     * keys come first and the files' own keys below each of them.
     *
     * @param array<int|string, mixed> $files
     * @return array<int|string, array<string, mixed>>
     */
    protected function getFiles(array $files): array
    {
        $out = [];

        foreach ($files as $field => $file) {
            if ($file instanceof UploadedFile) {
                $out[$field] = $this->getFile($file);
            } elseif (\is_array($file)) {
                foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $key) {
                    $out[$field][$key] = $this->getColumn($file, $key);
                }
            }
        }

        return $out;
    }

    /**
     * @return array{name: string, type: string, tmp_name: string, error: int, size: int}
     */
    protected function getFile(UploadedFile $file): array
    {
        return [
            'name' => $file->getClientOriginalName(),
            'type' => $file->getClientMimeType(),
            'tmp_name' => $file->getPathname(),
            'error' => $file->getError(),
            'size' => ($file->getError() === UPLOAD_ERR_OK) ? (int) $file->getSize() : 0,
        ];
    }

    /**
     * @param array<int|string, mixed> $files
     * @return array<int|string, mixed>
     */
    protected function getColumn(array $files, string $key): array
    {
        $column = [];

        foreach ($files as $name => $file) {
            if ($file instanceof UploadedFile) {
                $column[$name] = $this->getFile($file)[$key];
            } elseif (\is_array($file)) {
                $column[$name] = $this->getColumn($file, $key);
            }
        }

        return $column;
    }
}
