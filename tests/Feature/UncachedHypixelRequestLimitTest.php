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

    namespace Tests\Feature;

    use App\Utilities\HypixelApiUsage;
    use Illuminate\Support\Facades\RateLimiter;
    use Illuminate\Support\Facades\Route;
    use Tests\TestCase;

    /**
     * The guild statistics pages each load up to a whole guild of players from the Hypixel API. Only
     * requests that reach the API count towards a visitor's hourly limit; cached pages are always served.
     *
     * @package Tests\Feature
     */
    class UncachedHypixelRequestLimitTest extends TestCase {
        private const string IP = '203.0.113.7';
        private const string OTHER_IP = '198.51.100.9';

        #[\Override]
        protected function setUp(): void {
            parent::setUp();

            config(['signatures.uncached_requests_per_hour' => 2]);

            foreach ([self::IP, self::OTHER_IP] as $ip) {
                RateLimiter::clear('hypixel-uncached:' . $ip);
            }

            Route::middleware('hypixel.uncached')->get('/_test/lookups/{count}', static function (int $count): string {
                for ($i = 0; $i < $count; $i++) {
                    if (!app(HypixelApiUsage::class)->allowsLookup()) {
                        return 'incomplete';
                    }
                }

                return 'served';
            });
        }

        /**
         * @return array<string, array{string}>
         */
        public static function guildStatisticsRoutes(): array {
            $routes = [];

            foreach (['guild.members', 'guild.members.general', 'guild.games.skywars', 'guild.games.bedwars', 'guild.games.tntgames', 'guild.games.megawalls', 'guild.games.murdermystery'] as $name) {
                $routes[$name] = [$name];
                $routes["{$name}.json"] = ["{$name}.json"];
            }

            return $routes;
        }

        #[\PHPUnit\Framework\Attributes\DataProvider('guildStatisticsRoutes')]
        public function testGuildStatisticsRoutesUseTheLimit(string $name): void {
            $this->assertContains('hypixel.uncached', Route::getRoutes()->getByName($name)->middleware());
        }

        public function testTheDefaultLimitIs180UncachedRequestsAnHour(): void {
            $this->assertSame(180, (require config_path('signatures.php'))['uncached_requests_per_hour']);
        }

        public function testCachedRequestsAreNeverCounted(): void {
            for ($i = 0; $i < 5; $i++) {
                $this->requestWithLookups(0)->assertOk();
            }

            $this->assertSame(0, (int) RateLimiter::attempts($this->key()));
        }

        public function testARequestThatReachesTheApiCountsOnce(): void {
            $this->requestWithLookups(3)->assertOk();

            $this->assertSame(1, (int) RateLimiter::attempts($this->key()));
        }

        public function testOverTheLimitOnlyRequestsThatNeedTheApiAreRefused(): void {
            $this->requestWithLookups(1)->assertOk();
            $this->requestWithLookups(1)->assertOk();

            $this->requestWithLookups(1)->assertStatus(429)->assertHeader('Retry-After');
            $this->requestWithLookups(0)->assertOk()->assertSee('served');
            $this->assertSame(2, (int) RateLimiter::attempts($this->key()), 'Refused requests must not count');
        }

        public function testTheLimitIsPerIp(): void {
            $this->requestWithLookups(1);
            $this->requestWithLookups(1);

            $this->requestWithLookups(1, self::OTHER_IP)->assertOk();
        }

        private function requestWithLookups(int $count, string $ip = self::IP): \Illuminate\Testing\TestResponse {
            return $this->call('GET', "/_test/lookups/{$count}", server: ['REMOTE_ADDR' => $ip]);
        }

        private function key(): string {
            return 'hypixel-uncached:' . self::IP;
        }
    }
