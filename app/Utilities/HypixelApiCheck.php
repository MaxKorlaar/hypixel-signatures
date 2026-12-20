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

    namespace App\Utilities;

    use Illuminate\Http\Client\ConnectionException;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\Http;
    use Spatie\Health\Checks\Check;
    use Spatie\Health\Checks\Result;

    /**
     * Fails when the Hypixel API refuses the site's key, so a throttled, revoked or missing key is
     * noticed before the signatures start failing. Asks the API for one player and reads the status,
     * the cause Hypixel gives and the RateLimit headers. Warns when less than a tenth of the key's
     * limit is left. The answer is cached, so the check runs every minute but uses one request of the
     * key per cache period (5 minutes by default).
     *
     * @package App\Utilities
     */
    class HypixelApiCheck extends Check {
        public const string PLAYER_URL = 'https://api.hypixel.net/v2/player';
        public const string PLAYER_UUID = 'b876ec32e396476ba1158438d83c67d4';
        public const string CACHE_KEY = 'health:hypixel-api-response';

        protected int $cacheMinutes = 5;

        public function cacheResponseForMinutes(int $minutes): static {
            $this->cacheMinutes = $minutes;

            return $this;
        }

        public function run(): Result {
            $result = Result::make();
            $apiKey = config('signatures.api_key');

            if (!is_string($apiKey) || $apiKey === '') {
                return $result->shortSummary('No key')->failed('HYPIXEL_API_KEY is not set.');
            }

            try {
                $response = $this->fetchResponse($apiKey);
            } catch (ConnectionException $exception) {
                return $result->shortSummary('Unreachable')->failed('Could not reach the Hypixel API: ' . $exception->getMessage());
            }

            ['status' => $status, 'success' => $success, 'cause' => $cause, 'limit' => $limit, 'remaining' => $remaining, 'reset' => $reset] = $response;

            $result->meta($response);

            if ($status === 429) {
                return $result->shortSummary('Throttled')->failed(
                    'The Hypixel API throttles the key: ' . ($cause ?? 'no cause given')
                    . ($limit !== null ? ". All {$limit} requests of this window are used" : '')
                    . ($reset !== null ? ", the window resets in {$reset} seconds" : '')
                    . '. Something is making more requests than the key allows.'
                );
            }

            if ($status === 403) {
                return $result->shortSummary('Key refused')->failed(
                    'The Hypixel API refuses the key: ' . ($cause ?? 'no cause given') . '. Check HYPIXEL_API_KEY or request a new key.'
                );
            }

            if ($status < 200 || $status >= 300 || $success !== true) {
                return $result->shortSummary("HTTP {$status}")->failed(
                    "The Hypixel API answered with HTTP {$status}: " . ($cause ?? 'no cause given') . '.'
                );
            }

            if ($limit !== null && $remaining !== null && $remaining < $limit / 10) {
                return $result->shortSummary("{$remaining}/{$limit} left")->warning(
                    "Only {$remaining} of the key's {$limit} requests are left in this window."
                );
            }

            return $result->shortSummary($limit !== null && $remaining !== null ? "{$remaining}/{$limit} left" : 'OK')->ok();
        }

        /**
         * @return array{status: int, success: mixed, cause: mixed, limit: int|null, remaining: int|null, reset: int|null}
         * @throws ConnectionException
         */
        private function fetchResponse(string $apiKey): array {
            return Cache::remember(self::CACHE_KEY, now()->addMinutes($this->cacheMinutes), function () use ($apiKey): array {
                $response = Http::withHeaders(['API-Key' => $apiKey])
                    ->timeout(10)
                    ->get(self::PLAYER_URL, ['uuid' => self::PLAYER_UUID]);

                return [
                    'status'    => $response->status(),
                    'success'   => $response->json('success'),
                    'cause'     => $response->json('cause'),
                    'limit'     => $this->intHeader($response->header('RateLimit-Limit')),
                    'remaining' => $this->intHeader($response->header('RateLimit-Remaining')),
                    'reset'     => $this->intHeader($response->header('RateLimit-Reset')),
                ];
            });
        }

        private function intHeader(string $value): ?int {
            return is_numeric($value) ? (int) $value : null;
        }
    }
