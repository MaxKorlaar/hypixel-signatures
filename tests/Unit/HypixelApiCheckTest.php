<?php
    /*
     * Copyright (c) 2026 Max Korlaar
     * All rights reserved.
     *
     * Redistribution and use in source and binary forms, with or without
     * modification, are permitted provided that the following conditions are met:
     *
     *  Redistributions of source code must retain the above copyright notice, this
     *   list of conditions and the following disclaimer.
     *
     *  Redistributions in binary form must reproduce the above copyright notice,
     *   this list of conditions, a visible attribution to the original author(s)
     *   of the software available to the public, and the following disclaimer
     *   in the documentation and/or other materials provided with the distribution.
     *
     *  Neither the name of the copyright holder nor the names of its
     *   contributors may be used to endorse or promote products derived from
     *   this software without specific prior written permission.
     *
     * THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS"
     * AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE
     * IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
     * DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT HOLDER OR CONTRIBUTORS BE LIABLE
     * FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL
     * DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR
     * SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER
     * CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY,
     * OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE
     * OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
     */

    namespace Tests\Unit;

    use App\Utilities\HypixelApiCheck;
    use Illuminate\Http\Client\Request;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\Http;
    use Spatie\Health\Enums\Status;
    use Tests\TestCase;

    /**
     * Runs HypixelApiCheck against faked Hypixel API responses.
     *
     * @package Tests\Unit
     */
    class HypixelApiCheckTest extends TestCase {
        #[\Override]
        protected function setUp(): void {
            parent::setUp();

            config(['signatures.api_key' => 'test-key', 'cache.default' => 'array']);
            Cache::forget(HypixelApiCheck::CACHE_KEY);
        }

        public function testPassesAndReportsTheRemainingRequests(): void {
            $this->fakeHypixel(['success' => true, 'player' => ['uuid' => HypixelApiCheck::PLAYER_UUID]], 200, remaining: 850);

            $result = HypixelApiCheck::new()->run();

            $this->assertTrue($result->status->equals(Status::ok()), $result->getNotificationMessage());
            $this->assertSame('850/900 left', $result->getShortSummary());
            Http::assertSent(static fn (Request $request): bool => $request->hasHeader('API-Key', 'test-key')
                && str_contains($request->url(), 'uuid=' . HypixelApiCheck::PLAYER_UUID));
        }

        public function testWarnsWhenTheKeyIsAlmostOutOfRequests(): void {
            $this->fakeHypixel(['success' => true, 'player' => []], 200, remaining: 40);

            $result = HypixelApiCheck::new()->run();

            $this->assertTrue($result->status->equals(Status::warning()));
            $this->assertSame('40/900 left', $result->getShortSummary());
        }

        public function testFailsWithTheCauseWhenTheKeyIsThrottled(): void {
            $this->fakeHypixel(['success' => false, 'cause' => 'Key throttle', 'throttle' => true], 429, remaining: 0, reset: 82);

            $result = HypixelApiCheck::new()->run();

            $this->assertTrue($result->status->equals(Status::failed()));
            $this->assertSame('Throttled', $result->getShortSummary());
            $this->assertStringContainsString('Key throttle', $result->getNotificationMessage());
            $this->assertStringContainsString('All 900 requests', $result->getNotificationMessage());
            $this->assertStringContainsString('82 seconds', $result->getNotificationMessage());
            $this->assertSame(429, $result->meta['status']);
        }

        public function testFailsWhenTheKeyIsRefused(): void {
            $this->fakeHypixel(['success' => false, 'cause' => 'Invalid API key'], 403);

            $result = HypixelApiCheck::new()->run();

            $this->assertTrue($result->status->equals(Status::failed()));
            $this->assertSame('Key refused', $result->getShortSummary());
            $this->assertStringContainsString('Invalid API key', $result->getNotificationMessage());
        }

        public function testFailsOnAServerError(): void {
            Http::fake([HypixelApiCheck::PLAYER_URL . '*' => Http::response('Bad Gateway', 502)]);

            $result = HypixelApiCheck::new()->run();

            $this->assertTrue($result->status->equals(Status::failed()));
            $this->assertSame('HTTP 502', $result->getShortSummary());
        }

        public function testFailsWhenTheApiCannotBeReached(): void {
            Http::fake([HypixelApiCheck::PLAYER_URL . '*' => Http::failedConnection()]);

            $result = HypixelApiCheck::new()->run();

            $this->assertTrue($result->status->equals(Status::failed()));
            $this->assertSame('Unreachable', $result->getShortSummary());
        }

        public function testReusesTheAnswerForFiveMinutes(): void {
            $this->fakeHypixel(['success' => false, 'cause' => 'Key throttle', 'throttle' => true], 429, remaining: 0);

            HypixelApiCheck::new()->run();
            $this->travel(4)->minutes();
            $result = HypixelApiCheck::new()->run();

            $this->assertTrue($result->status->equals(Status::failed()), 'A cached failure must keep failing');
            Http::assertSentCount(1);

            $this->travel(2)->minutes();
            HypixelApiCheck::new()->run();

            Http::assertSentCount(2);
        }

        public function testTheCachePeriodCanBeChanged(): void {
            $this->fakeHypixel(['success' => true, 'player' => []], 200);

            HypixelApiCheck::new()->cacheResponseForMinutes(15)->run();
            $this->travel(14)->minutes();
            HypixelApiCheck::new()->cacheResponseForMinutes(15)->run();

            Http::assertSentCount(1);
        }

        public function testDoesNotCacheAFailedConnection(): void {
            Http::fake([HypixelApiCheck::PLAYER_URL . '*' => Http::failedConnection()]);

            HypixelApiCheck::new()->run();
            HypixelApiCheck::new()->run();

            Http::assertSentCount(2);
        }

        public function testFailsWithoutCallingTheApiWhenNoKeyIsSet(): void {
            config(['signatures.api_key' => null]);
            Http::fake();

            $result = HypixelApiCheck::new()->run();

            $this->assertTrue($result->status->equals(Status::failed()));
            $this->assertSame('No key', $result->getShortSummary());
            Http::assertNothingSent();
        }

        /**
         * @param array<string, mixed> $body
         */
        private function fakeHypixel(array $body, int $status, int $remaining = 899, int $reset = 300): void {
            Http::fake([
                HypixelApiCheck::PLAYER_URL . '*' => Http::response($body, $status, [
                    'RateLimit-Limit'     => '900',
                    'RateLimit-Remaining' => (string) $remaining,
                    'RateLimit-Reset'     => (string) $reset,
                ]),
            ]);
        }
    }
