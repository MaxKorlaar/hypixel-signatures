<?php

    namespace Tests\Feature;

    use Illuminate\Console\Scheduling\Event;
    use Illuminate\Console\Scheduling\Schedule;
    use Tests\TestCase;

    /**
     * Class ScheduleTest
     *
     * @package Tests\Feature
     */
    class ScheduleTest extends TestCase {
        public function test_health_check_history_is_pruned_daily(): void {
            $event = collect(app(Schedule::class)->events())
                ->first(fn(Event $event): bool => str_contains((string) $event->command, 'HealthCheckResultHistoryItem'));

            $this->assertNotNull($event);
            $this->assertStringContainsString('model:prune', (string) $event->command);
            $this->assertSame('0 0 * * *', $event->expression);
        }
    }
