<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Tests\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Stijnhau\ChatBundle\Chat;
use Stijnhau\ChatBundle\Query\ChatReader;
use Stijnhau\ChatBundle\StijnhauChatBundle;
use Stijnhau\ChatBundle\Tests\App\Entity\CityMessage;
use Stijnhau\ChatBundle\Tests\App\Entity\RaceMessage;
use Stijnhau\ChatBundle\Tests\App\Entity\User;
use Stijnhau\LiveUpdateBundle\StijnhauLiveUpdateBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/** "test": a room for everyone, live, limited (CityMessage). "race": the defaults, with hidden lines (RaceMessage). */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new StijnhauLiveUpdateBundle();
        yield new StijnhauChatBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_chat_bundle_tests/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_chat_bundle_tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $race = 'race' === $this->environment;
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'translator' => ['fallbacks' => ['en']],
            'default_locale' => 'en',
            'rate_limiter' => ['chat' => ['policy' => 'fixed_window', 'limit' => 5, 'interval' => '1 hour', 'lock_factory' => null, 'storage_service' => InMemoryStorage::class]],
        ]);
        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///:memory:'],
            'orm' => ['mappings' => ['TestApp' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Entity',
                'prefix' => 'Stijnhau\ChatBundle\Tests\App\Entity',
            ]]],
        ]);
        $container->extension('stijnhau_live_update', [
            'topic_prefix' => 'urn:test',
            'url' => 'http://hub.invalid/.well-known/mercure',
            'secret' => 'a-secret-for-the-tests-of-at-least-256-bits',
            'record' => true,
        ]);
        $container->extension('stijnhau_chat', $race ? [
            'user_class' => User::class,
            'message_class' => RaceMessage::class,
            'max_length' => 20,
            'page_size' => 2,
        ] : [
            'user_class' => User::class,
            'message_class' => CityMessage::class,
            'room_field' => 'gang',
            'page_size' => 2,
            'limiter' => 'chat',
            'live_rooms' => Rooms::class,
        ]);

        $services = $container->services()->defaults()->autowire()->autoconfigure();
        $services->set(InMemoryStorage::class);
        $services->set(Rooms::class);
        $services->set(ClosedRoomGuard::class);
        // Private services nothing uses are dropped: these keep them for the tests.
        $services->alias('test.chat', Chat::class)->public();
        $services->alias('test.reader', ChatReader::class)->public();
        $services->set('clock', MockClock::class)->args(['2026-01-01 12:00:00', 'UTC'])->public();
    }
}
