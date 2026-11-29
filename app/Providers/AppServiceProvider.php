<?php

declare(strict_types=1);

namespace App\Providers;

use App\Account\Account;
use App\Account\AccountRepository;
use App\Account\AccountUserProvider;
use App\Annotation\AnnotationAccess;
use App\Annotation\AnnotationFields;
use App\Iiif\UriScheme;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Pcw\Iiif\Presentation\Input\PresentationInput;
use Pcw\Iiif\Presentation\Mapping\AnnotationMappingConfig;
use Pcw\Iiif\Presentation\Mapping\IdStrategy;
use Pcw\Iiif\Presentation\Mapping\PublishingIdStrategy;

/**
 * Registers what Laravel can't build on its own: php-iiif's services, which need settings, and
 * the login's user provider. Every other class (storage, access, changesets, controllers) is built
 * by the service container from its constructor. (Drupal: the module's services.yml.)
 */
final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Mints (and reads back) the tender's URIs under {APP_URL}/iiif/3: items, canvases,
        // annotations, AnnotationPages, collections and search.
        $this->app->singleton(PublishingIdStrategy::class, static fn (): PublishingIdStrategy => UriScheme::idStrategy((string) config('app.url')));
        $this->app->alias(PublishingIdStrategy::class, IdStrategy::class);

        // The annotation entity's fields, read by php-iiif's AnnotationParser and AnnotationMapper.
        $this->app->singleton(AnnotationMappingConfig::class, static fn (): AnnotationMappingConfig => AnnotationFields::mapping());

        // Checks and cleans an untrusted table of contents: at most two levels (tender WP5).
        $this->app->singleton(PresentationInput::class, static fn (): PresentationInput => new PresentationInput(maxBytes: 512 * 1024, maxRangeLevels: 2));
    }

    public function boot(): void
    {
        // config/auth.php's "accounts" driver: users from the Drupal-shaped tables.
        Auth::provider('accounts', fn (): AccountUserProvider => new AccountUserProvider(
            $this->app->make(AccountRepository::class),
            $this->app->make(Hasher::class),
        ));

        // Every page's navbar: who is logged in, and the moderation link for moderators.
        View::composer('layout', function (\Illuminate\View\View $view): void {
            $account = Auth::user();
            $view->with([
                'account' => $account instanceof Account ? $account : null,
                'canModerate' => $account instanceof Account && $this->app->make(AnnotationAccess::class)->canModerate($account),
            ]);
        });
    }
}
