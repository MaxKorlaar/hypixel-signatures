<?php
    /*
 * Copyright (c) 2020-2024 Max Korlaar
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

    namespace App\Providers;

    use App\Utilities\HypixelApiCheck;
    use App\Utilities\HypixelApiUsage;
    use App\Utilities\QueuePreforkCheck;
    use Illuminate\Routing\UrlGenerator;
    use Illuminate\Support\ServiceProvider;
    use Spatie\Health\Checks\Checks\CacheCheck;
    use Spatie\Health\Checks\Checks\DatabaseCheck;
    use Spatie\Health\Checks\Checks\DebugModeCheck;
    use Spatie\Health\Checks\Checks\EnvironmentCheck;
    use Spatie\Health\Checks\Checks\HorizonCheck;
    use Spatie\Health\Checks\Checks\QueueCheck;
    use Spatie\Health\Checks\Checks\ScheduleCheck;
    use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
    use Spatie\Health\Facades\Health;

    /**
     * Class AppServiceProvider
     *
     * @package App\Providers
     */
    class AppServiceProvider extends ServiceProvider {
        /**
         * Register any application services.
         */
        #[\Override]
        public function register(): void {
            $this->app->scoped(HypixelApiUsage::class);
        }

        /**
         * Bootstrap any application services.
         *
         *
         */
        public function boot(UrlGenerator $urlGenerator): void {
            if (config('app.force_https')) {
                $urlGenerator->forceScheme('https');
            }

            Health::checks([
                HorizonCheck::new(),
                ScheduleCheck::new(),
                CacheCheck::new(),
                DatabaseCheck::new(),
                DebugModeCheck::new(),
                EnvironmentCheck::new(),
                QueueCheck::new(),
                QueuePreforkCheck::new(),
                HypixelApiCheck::new(),
            ]);
        }
    }
