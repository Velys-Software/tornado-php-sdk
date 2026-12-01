<?php

declare(strict_types=1);

namespace TornadoApi;

use TornadoApi\Internal\Secret;

/**
 * Inline storage credentials for one job (`storage` field of `POST /jobs`,
 * body of `DELETE /jobs/{id}/file`).
 *
 * Credentials never appear in var_dump(), print_r() or var_export() output,
 * and the object refuses to be serialized.
 */
final class Storage
{
    /**
     * @param array<string, string> $fields  non-secret fields
     * @param array<string, Secret> $secrets secret fields
     */
    private function __construct(
        private readonly string $provider,
        private readonly array $fields,
        private readonly array $secrets,
    ) {
    }

    /**
     * S3 or S3-compatible storage (AWS S3, Cloudflare R2, MinIO...).
     *
     * @param string      $endpoint     for example `https://s3.us-east-1.amazonaws.com`
     * @param string      $region       AWS region, or `auto` for R2
     * @param string|null $folderPrefix for example `downloads/2024/`
     * @param string|null $baseFolder   top-level folder (API default: `videos`)
     */
    public static function s3(
        string $endpoint,
        string $bucket,
        string $region,
        #[\SensitiveParameter] string $accessKey,
        #[\SensitiveParameter] string $secretKey,
        ?string $folderPrefix = null,
        ?string $baseFolder = null,
    ): self {
        return new self(
            's3',
            self::withOptional(['endpoint' => $endpoint, 'bucket' => $bucket, 'region' => $region], $folderPrefix, $baseFolder),
            ['access_key' => new Secret($accessKey), 'secret_key' => new Secret($secretKey)],
        );
    }

    /**
     * Azure Blob Storage. Provide at least one of `$accountKey` or `$sasToken`;
     * when both are set, the API uses the account key.
     */
    public static function blob(
        string $accountName,
        string $container,
        #[\SensitiveParameter] ?string $accountKey = null,
        #[\SensitiveParameter] ?string $sasToken = null,
        ?string $folderPrefix = null,
        ?string $baseFolder = null,
    ): self {
        $secrets = [];
        if ($accountKey !== null) {
            $secrets['account_key'] = new Secret($accountKey);
        }
        if ($sasToken !== null) {
            $secrets['sas_token'] = new Secret($sasToken);
        }

        return new self(
            'blob',
            self::withOptional(['account_name' => $accountName, 'container' => $container], $folderPrefix, $baseFolder),
            $secrets,
        );
    }

    /**
     * Google Cloud Storage.
     *
     * @param string $serviceAccountJson full service account JSON, as a string
     */
    public static function gcs(
        string $projectId,
        string $bucket,
        #[\SensitiveParameter] string $serviceAccountJson,
        ?string $folderPrefix = null,
        ?string $baseFolder = null,
    ): self {
        return new self(
            'gcs',
            self::withOptional(['project_id' => $projectId, 'bucket' => $bucket], $folderPrefix, $baseFolder),
            ['service_account_json' => new Secret($serviceAccountJson)],
        );
    }

    /**
     * Alibaba Cloud OSS.
     *
     * @param string $endpoint for example `https://oss-cn-hangzhou.aliyuncs.com`
     */
    public static function oss(
        string $endpoint,
        string $bucket,
        #[\SensitiveParameter] string $accessKeyId,
        #[\SensitiveParameter] string $accessKeySecret,
        ?string $folderPrefix = null,
        ?string $baseFolder = null,
    ): self {
        return new self(
            'oss',
            self::withOptional(['endpoint' => $endpoint, 'bucket' => $bucket], $folderPrefix, $baseFolder),
            ['access_key_id' => new Secret($accessKeyId), 'access_key_secret' => new Secret($accessKeySecret)],
        );
    }

    public function provider(): string
    {
        return $this->provider;
    }

    /**
     * The JSON object sent to the API, credentials included.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        $data = ['provider' => $this->provider] + $this->fields;
        foreach ($this->secrets as $name => $secret) {
            $data[$name] = $secret->reveal();
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['provider' => $this->provider] + $this->fields + array_map(static fn (): string => '[redacted]', $this->secrets);
    }

    /**
     * @return array<never>
     */
    public function __serialize(): array
    {
        throw new \LogicException('Storage credentials cannot be serialized.');
    }

    /**
     * @param array<mixed> $data
     */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('Storage credentials cannot be unserialized.');
    }

    /**
     * @param array<string, string> $fields
     *
     * @return array<string, string>
     */
    private static function withOptional(array $fields, ?string $folderPrefix, ?string $baseFolder): array
    {
        if ($folderPrefix !== null) {
            $fields['folder_prefix'] = $folderPrefix;
        }
        if ($baseFolder !== null) {
            $fields['base_folder'] = $baseFolder;
        }

        return $fields;
    }
}
