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

    use App\Utilities\HypixelAPI;
    use App\Utilities\HypixelApiThrottle;
    use App\Utilities\HypixelApiThrottledException;
    use App\Utilities\HypixelApiUsage;
    use App\Utilities\LaravelLogger;
    use App\Utilities\ThrottleAwareFetcher;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\Log;
    use Plancke\HypixelPHP\cache\CacheHandler;
    use Plancke\HypixelPHP\exceptions\BadResponseCodeException;
    use Plancke\HypixelPHP\fetch\Fetcher;
    use Plancke\HypixelPHP\fetch\Response;
    use Plancke\HypixelPHP\HypixelPHP;
    use Tests\TestCase;

    /**
     * Checks that a 429 from Hypixel pauses API requests for the backoff, so cached data is served
     * instead of asking a throttled key again on every page view.
     *
     * @package Tests\Unit
     */
    class ThrottleAwareFetcherTest extends TestCase {
        private const string API_KEY = '1b4e28ba-2fa1-41d2-883f-0016d3cca427';
        private const string PLAYER_URL = Fetcher::BASE_URL . 'player?uuid=b876ec32e396476ba1158438d83c67d4';

        #[\Override]
        protected function setUp(): void {
            parent::setUp();

            config(['signatures.api_key' => self::API_KEY, 'signatures.api_throttle_backoff' => 60, 'cache.default' => 'array']);
            Cache::forget(HypixelApiThrottle::CACHE_KEY);
        }

        public function testA429StartsTheBackoffAndIsRethrown(): void {
            $fetcher = $this->fetcherAnswering(429);

            try {
                $fetcher->getURLContents(self::PLAYER_URL);
                $this->fail('The 429 should be rethrown');
            } catch (BadResponseCodeException $exception) {
                $this->assertSame(429, $exception->getActualCode());
                $this->assertNotInstanceOf(HypixelApiThrottledException::class, $exception);
            }

            $this->assertTrue(HypixelApiThrottle::isActive());
        }

        public function testSkipsHypixelRequestsDuringTheBackoff(): void {
            HypixelApiThrottle::activate();
            $fetcher = $this->fetcherAnswering(200);

            try {
                $fetcher->getURLContents(self::PLAYER_URL);
                $this->fail('The request should have been skipped');
            } catch (HypixelApiThrottledException $exception) {
                $this->assertSame(429, $exception->getActualCode());
            }

            $this->assertSame(0, $fetcher->requests);
        }

        public function testRequestsAgainOnceTheBackoffHasPassed(): void {
            HypixelApiThrottle::activate();
            $this->travel(61)->seconds();
            $fetcher = $this->fetcherAnswering(200);

            $response = $fetcher->getURLContents(self::PLAYER_URL);

            $this->assertTrue($response->wasSuccessful());
            $this->assertSame(1, $fetcher->requests);
        }

        public function testSkipsAndRecordsLookupsRefusedForAVisitorOverTheLimit(): void {
            app(HypixelApiUsage::class)->useCacheOnly();
            $fetcher = $this->fetcherAnswering(200);

            try {
                $fetcher->getURLContents(self::PLAYER_URL);
                $this->fail('The request should have been skipped');
            } catch (HypixelApiThrottledException) {
            }

            $this->assertSame(0, $fetcher->requests);
            $this->assertTrue(app(HypixelApiUsage::class)->refusedLookups());
        }

        public function testCountsLookupsThatReachTheApi(): void {
            $this->fetcherAnswering(200)->getURLContents(self::PLAYER_URL);

            $this->assertTrue(app(HypixelApiUsage::class)->madeLookups());
        }

        public function testOtherErrorsDoNotStartTheBackoff(): void {
            $fetcher = $this->fetcherAnswering(502);

            try {
                $fetcher->getURLContents(self::PLAYER_URL);
            } catch (BadResponseCodeException) {
            }

            $this->assertFalse(HypixelApiThrottle::isActive());
        }

        public function testOtherHostsAreNotAffected(): void {
            HypixelApiThrottle::activate();
            $fetcher = $this->fetcherAnswering(200);

            $fetcher->getURLContents('https://api.mojang.com/users/profiles/minecraft/Notch');

            $this->assertSame(1, $fetcher->requests);
        }

        public function testHypixelApiUsesTheFetcherAndKeepsCachedDataWhileThrottled(): void {
            $api = new HypixelAPI();
            $this->assertInstanceOf(ThrottleAwareFetcher::class, $api->getApi()->getFetcher());
            $this->assertSame(0, $api->getApi()->getCacheHandler()->getGlobalTime());

            HypixelApiThrottle::activate();
            $throttledApi = new HypixelAPI();

            $this->assertSame(CacheHandler::MAX_CACHE_TIME, $throttledApi->getApi()->getCacheHandler()->getGlobalTime());
        }

        public function testSkippedRequestsAreNotLogged(): void {
            Log::spy();
            $logger = new LaravelLogger(new HypixelPHP(self::API_KEY));
            $exception = $this->thrownBy(fn () => $this->fetcherAnswering(200)->getURLContents(self::PLAYER_URL), throttled: true);

            $logger->log(LOG_ERR, $exception->getMessage());
            $logger->log(LOG_ERR, $exception->getTraceAsString());

            Log::shouldNotHaveReceived('log');
            Log::shouldNotHaveReceived('stack');
        }

        public function testTheFirst429IsStillLogged(): void {
            $logger = new LaravelLogger(new HypixelPHP(self::API_KEY));
            $exception = $this->thrownBy(fn () => $this->fetcherAnswering(429)->getURLContents(self::PLAYER_URL), throttled: false);

            Log::shouldReceive('stack')->once()->with(['daily'])->andReturnSelf();
            Log::shouldReceive('log')->once()->withArgs(static fn (string $level, string $line): bool => $line === 'Bad Response Code (200/429)');

            $logger->log(LOG_ERR, $exception->getMessage());
        }

        private function thrownBy(callable $callback, bool $throttled): BadResponseCodeException {
            if ($throttled) {
                HypixelApiThrottle::activate();
            }

            try {
                $callback();
            } catch (BadResponseCodeException $exception) {
                return $exception;
            }

            $this->fail('Expected a BadResponseCodeException');
        }

        private function fetcherAnswering(int $status): ThrottleAwareFetcher {
            return new class(new HypixelPHP(self::API_KEY), $status) extends ThrottleAwareFetcher {
                public int $requests = 0;

                public function __construct(HypixelPHP $hypixelPHP, private readonly int $status) {
                    parent::__construct($hypixelPHP);
                }

                protected function fetchFromNetwork(string $url, array $options): Response {
                    $this->requests++;

                    if ($this->status !== 200) {
                        throw new BadResponseCodeException(200, $this->status);
                    }

                    $response = new Response();
                    $response->setSuccessful(true);
                    $response->setData([]);

                    return $response;
                }
            };
        }
    }
