<?php

declare(strict_types=1);

namespace TornadoApi;

/**
 * One job of `POST /jobs/bulk`: a URL and an optional filename (without extension).
 */
final class BulkItem
{
    public function __construct(
        public readonly string $url,
        public readonly ?string $filename = null,
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        $item = ['url' => $this->url];
        if ($this->filename !== null) {
            $item['filename'] = $this->filename;
        }

        return $item;
    }
}
