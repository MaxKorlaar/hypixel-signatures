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

    namespace App\Http\Middleware;

    use App\Utilities\HypixelApiUsage;
    use Closure;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\RateLimiter;
    use Symfony\Component\HttpFoundation\Response;

    /**
     * Limits how many requests per IP may reach the Hypixel API, without counting requests that are
     * answered from the cache. Over the limit, a request is still served if everything it needs is
     * cached; only a request that would need the API gets the rate limit page.
     *
     * @package App\Http\Middleware
     */
    class LimitUncachedHypixelRequests {
        public function handle(Request $request, Closure $next): Response {
            $key = 'hypixel-uncached:' . $request->ip();
            $usage = new HypixelApiUsage();
            app()->instance(HypixelApiUsage::class, $usage);

            $usage->useCacheOnly(RateLimiter::tooManyAttempts($key, config('signatures.uncached_requests_per_hour')));

            $response = $next($request);

            if ($usage->refusedLookups()) {
                $retryAfter = RateLimiter::availableIn($key);

                return response()->view('errors.429', ['retry_after' => $retryAfter], 429)->header('Retry-After', (string) $retryAfter);
            }

            if ($usage->madeLookups()) {
                RateLimiter::hit($key, 3600);
            }

            return $response;
        }
    }
