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

    /**
     * Counts the Hypixel API lookups one request (or one queued job) makes. In cache-only mode it
     * refuses them instead, so a visitor over their limit can still see what is cached.
     *
     * @package App\Utilities
     */
    class HypixelApiUsage {
        protected bool $cacheOnly = false;
        protected int $lookups = 0;
        protected int $refusedLookups = 0;

        public function useCacheOnly(bool $cacheOnly = true): void {
            $this->cacheOnly = $cacheOnly;
        }

        /**
         * Call before a lookup that will reach the Hypixel API. Returns false when the lookup must be skipped.
         */
        public function allowsLookup(): bool {
            if ($this->cacheOnly) {
                $this->refusedLookups++;

                return false;
            }

            $this->lookups++;

            return true;
        }

        public function madeLookups(): bool {
            return $this->lookups > 0;
        }

        public function refusedLookups(): bool {
            return $this->refusedLookups > 0;
        }
    }
