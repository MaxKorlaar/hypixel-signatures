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

    use Plancke\HypixelPHP\exceptions\BadResponseCodeException;
    use Plancke\HypixelPHP\exceptions\CurlException;
    use Plancke\HypixelPHP\fetch\Fetcher;
    use Plancke\HypixelPHP\fetch\impl\DefaultCurlFetcher;
    use Plancke\HypixelPHP\fetch\Response;

    /**
     * hypixel-php's curl fetcher, but it stops calling the Hypixel API for a while after a 429, so a
     * throttled key is not hit again on every page view, and skips calls that HypixelApiUsage refuses
     * for a visitor over their limit. Other hosts (such as Mojang) are not affected.
     *
     * @package App\Utilities
     */
    class ThrottleAwareFetcher extends DefaultCurlFetcher {
        /**
         * @throws BadResponseCodeException
         * @throws CurlException
         */
        public function getURLContents(string $url, $options = []): Response {
            $isHypixelApi = str_starts_with($url, Fetcher::BASE_URL);

            if ($isHypixelApi && (HypixelApiThrottle::isActive() || !app(HypixelApiUsage::class)->allowsLookup())) {
                throw new HypixelApiThrottledException();
            }

            try {
                return $this->fetchFromNetwork($url, $options);
            } catch (BadResponseCodeException $exception) {
                if ($isHypixelApi && $exception->getActualCode() === 429) {
                    HypixelApiThrottle::activate();
                }

                throw $exception;
            }
        }

        /**
         * @param array<string, mixed> $options
         *
         * @throws BadResponseCodeException
         * @throws CurlException
         */
        protected function fetchFromNetwork(string $url, array $options): Response {
            return parent::getURLContents($url, $options);
        }
    }
