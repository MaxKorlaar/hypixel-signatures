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

    use Illuminate\Cache\RateLimiting\Limit;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\RateLimiter;
    use Illuminate\Support\Facades\Route;
    use Tests\TestCase;

    /**
     * The guild statistics pages each load up to a whole guild of players from the Hypixel API, so
     * they share a tight per-IP limit for page views and a looser one for the pages' JSON polling.
     *
     * @package Tests\Feature
     */
    class GuildStatisticsRateLimitTest extends TestCase {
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
        public function testRouteUsesTheGuildStatisticsLimiter(string $name): void {
            $this->assertContains('throttle:guild-statistics', Route::getRoutes()->getByName($name)->middleware());
        }

        public function testPageViewsAreLimitedTo60AnHourPerIp(): void {
            $limit = $this->limitFor('guild.games.bedwars', '203.0.113.7');

            $this->assertSame(60, $limit->maxAttempts);
            $this->assertSame(3600, $limit->decaySeconds);
            $this->assertSame('page:203.0.113.7', $limit->key);
        }

        public function testJsonPollingHasItsOwnLargerLimit(): void {
            $limit = $this->limitFor('guild.games.bedwars.json', '203.0.113.7');

            $this->assertSame(1200, $limit->maxAttempts);
            $this->assertSame('json:203.0.113.7', $limit->key);
        }

        private function limitFor(string $routeName, string $ip): Limit {
            $route = Route::getRoutes()->getByName($routeName);
            $request = Request::create('/', 'GET', server: ['REMOTE_ADDR' => $ip]);
            $request->setRouteResolver(static fn () => $route);

            return RateLimiter::limiter('guild-statistics')($request);
        }
    }
