<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TornadoApi\Model\Batch;
use TornadoApi\Model\BulkResult;
use TornadoApi\Model\CancelResult;
use TornadoApi\Model\CreateJobResult;
use TornadoApi\Model\Job;
use TornadoApi\Model\JobList;
use TornadoApi\Model\RetryResult;
use TornadoApi\Webhook;

/**
 * Every response field of the API reference (tests/documented_fields.json) must
 * be readable through a typed property, not only through `raw`.
 */
final class DocumentedFieldsTest extends TestCase
{
    private const NOTICE = [
        'code' => 'beginning_unavailable',
        'message' => 'The file starts at about 33037 s into the video.',
        'estimated_start_seconds' => 33037.998,
        'first_served_segment' => 16519,
        'delivered_seconds' => 9862.002,
        'source_duration_seconds' => 42900,
    ];

    /**
     * @return iterable<string, array{string, list<callable(array<string, mixed>): object>}>
     */
    public static function documentedFields(): iterable
    {
        $models = [
            'job' => [Job::fromArray(...)],
            'job_list' => [JobList::fromArray(...), Job::fromArray(...)],
            'create' => [CreateJobResult::fromArray(...)],
            'bulk' => [BulkResult::fromArray(...)],
            'retry' => [RetryResult::fromArray(...)],
            'batch' => [Batch::fromArray(...)],
            'cancel' => [CancelResult::fromArray(...)],
        ];
        $documented = json_decode((string) file_get_contents(__DIR__ . '/../documented_fields.json'), true, 512, \JSON_THROW_ON_ERROR);
        unset($documented['source']);
        foreach ($documented as $group => $fields) {
            foreach ($fields as $field) {
                yield "$group.$field" => [$field, $models[$group]];
            }
        }
    }

    /**
     * @param list<callable(array<string, mixed>): object> $models
     */
    #[DataProvider('documentedFields')]
    public function testFieldHasATypedProperty(string $field, array $models): void
    {
        $typed = static function (callable $model, array $data): string {
            $properties = get_object_vars($model($data));
            unset($properties['raw']);

            return print_r($properties, true);
        };
        // One value per JSON type: the SDK reads a value of an unexpected type as null.
        foreach (['7', true, ['a'], [7], [['id' => 'a']]] as $value) {
            foreach ($models as $model) {
                if ($typed($model, [$field => $value]) !== $typed($model, [])) {
                    $this->addToAssertionCount(1);

                    return;
                }
            }
        }
        self::fail("The SDK drops the documented field $field.");
    }

    public function testContentNoticeOnTheJobAndOnTheWebhook(): void
    {
        $event = Webhook::decodePayload(json_encode(['type' => Webhook::JOB_COMPLETED, 'content_notice' => self::NOTICE], \JSON_THROW_ON_ERROR));

        foreach ([Job::fromArray(['content_notice' => self::NOTICE])->contentNotice, Webhook::contentNotice($event)] as $notice) {
            self::assertNotNull($notice);
            self::assertSame(array_values(self::NOTICE), [
                $notice->code,
                $notice->message,
                $notice->estimatedStartSeconds,
                $notice->firstServedSegment,
                $notice->deliveredSeconds,
                $notice->sourceDurationSeconds,
            ]);
        }
        self::assertNull(Job::fromArray([])->contentNotice);
        self::assertNull(Webhook::contentNotice(['type' => Webhook::JOB_COMPLETED]));
    }
}
