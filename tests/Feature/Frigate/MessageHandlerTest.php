<?php

namespace Tests\Feature\Frigate;

use App\Jobs\IngestFrigateReview;
use App\Services\Frigate\MessageHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MessageHandlerTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_review_is_queued_on_the_critical_queue()
    {
        Queue::fake();

        app(MessageHandler::class)->handle('frigate/reviews', (string) json_encode(ReviewIngestionTest::payload('new')));

        Queue::assertPushedOn('critical', IngestFrigateReview::class);
    }

    public function test_malformed_oversized_or_invalid_messages_are_dropped()
    {
        Queue::fake();
        $handler = app(MessageHandler::class);

        $handler->handle('frigate/reviews', '{pas du json');
        $handler->handle('frigate/reviews', '"une chaîne"');
        $handler->handle('frigate/reviews', (string) json_encode(['type' => 'new']));
        $handler->handle('frigate/reviews', str_repeat('a', 70000));

        Queue::assertNothingPushed();
    }

    public function test_other_topics_are_ignored()
    {
        Queue::fake();

        app(MessageHandler::class)->handle('frigate/events', (string) json_encode(ReviewIngestionTest::payload('new')));

        Queue::assertNothingPushed();
    }

    public function test_availability_is_tracked()
    {
        $handler = app(MessageHandler::class);

        $handler->handle('frigate/available', 'online');
        $this->assertSame('online', Cache::get(MessageHandler::AVAILABILITY_CACHE_KEY)['state']);

        $handler->handle('frigate/available', '<script>');
        $this->assertSame('unknown', Cache::get(MessageHandler::AVAILABILITY_CACHE_KEY)['state']);
    }
}
