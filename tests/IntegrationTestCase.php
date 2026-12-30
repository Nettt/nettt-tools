<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Tests;

use Illuminate\Support\Facades\File;
use Inertia\ServiceProvider as InertiaServiceProvider;
use Livewire\LivewireServiceProvider;
use Rebing\GraphQL\GraphQLServiceProvider;
use Statamic\Providers\StatamicServiceProvider;
use Statamic\Statamic;

abstract class IntegrationTestCase extends TestCase
{
    protected string $contentPath;

    protected function getPackageProviders($app): array
    {
        return array_values(array_filter([
            GraphQLServiceProvider::class,
            StatamicServiceProvider::class,
            InertiaServiceProvider::class,
            LivewireServiceProvider::class,
            ...parent::getPackageProviders($app),
        ], class_exists(...)));
    }

    protected function getPackageAliases($app): array
    {
        return class_exists(Statamic::class) ? ['Statamic' => Statamic::class] : [];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $this->contentPath = sys_get_temp_dir().'/nettt-tools-'.uniqid();

        $config = $app['config'];
        $config->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $config->set('session.driver', 'array');
        $config->set('filesystems.disks.assets', ['driver' => 'local', 'root' => $this->contentPath.'/uploads']);

        if (! class_exists(Statamic::class)) {
            return;
        }

        foreach (array_keys($config->get('statamic.stache.stores', [])) as $store) {
            $config->set("statamic.stache.stores.{$store}.directory", "{$this->contentPath}/{$store}");
        }

        $config->set('statamic.stache.watcher', false);
        $config->set('statamic.users.repository', 'file');
        $config->set('statamic.forms.forms', $this->contentPath.'/forms');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->contentPath);

        parent::tearDown();
    }
}
