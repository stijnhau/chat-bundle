<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle;

use Stijnhau\ChatBundle\Model\AbstractChatMessage;
use Stijnhau\ChatBundle\Model\ChatUserInterface;
use Stijnhau\ChatBundle\Query\ChatReader;
use Stijnhau\ChatBundle\Security\ChatGuardInterface;
use Stijnhau\ChatBundle\Security\MuteGuard;
use Stijnhau\LiveUpdateBundle\LiveUpdates;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * stijnhau_chat:
 *     user_class: App\Entity\User              # implements ChatUserInterface
 *     message_class: App\Entity\ChatMessage    # extends AbstractChatMessage
 *     room_field: room                         # the message's association to its room
 *     max_length: 500                          # at most the body column's length
 *     page_size: 50                            # lines per page of history
 *     limiter: ~                               # a framework.rate_limiter name: lines per user, over all rooms
 *     live_rooms: ~                            # a LiveRoomsInterface service id; default: nothing goes live
 */
final class StijnhauChatBundle extends AbstractBundle
{
    protected string $extensionAlias = 'stijnhau_chat';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('user_class')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('message_class')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('room_field')->defaultValue('room')->cannotBeEmpty()->end()
                ->integerNode('max_length')->defaultValue(500)->min(1)->end()
                ->integerNode('page_size')->defaultValue(50)->min(1)->end()
                ->scalarNode('limiter')->defaultNull()->end()
                ->scalarNode('live_rooms')->defaultNull()->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $resolve = [];
        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            if (isset($config['user_class'])) {
                $resolve[ChatUserInterface::class] = $config['user_class'];
            }
        }

        $builder->prependExtensionConfig('doctrine', ['orm' => [
            'resolve_target_entities' => $resolve,
            'mappings' => [
                'StijnhauChatBundle' => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => __DIR__.'/Model',
                    'prefix' => 'Stijnhau\ChatBundle\Model',
                ],
            ],
        ]]);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!is_subclass_of($config['message_class'], AbstractChatMessage::class)) {
            throw new \InvalidArgumentException(\sprintf('stijnhau_chat.message_class (%s) must extend %s.', $config['message_class'], AbstractChatMessage::class));
        }

        $builder->registerForAutoconfiguration(ChatGuardInterface::class)->addTag('stijnhau_chat.guard');

        $services = $container->services()->defaults()->private();

        $services->set(MuteGuard::class)->tag('stijnhau_chat.guard', ['priority' => -100]);

        $services->set(ChatReader::class)
            ->args([service('doctrine.orm.entity_manager'), $config['message_class'], $config['room_field'], $config['page_size']]);

        $services->set(Chat::class)
            ->args([
                service('doctrine.orm.entity_manager'),
                service('clock'),
                service('event_dispatcher'),
                service(LiveUpdates::class),
                $config['message_class'],
                $config['max_length'],
                tagged_iterator('stijnhau_chat.guard'),
                null !== $config['limiter'] ? service('limiter.'.$config['limiter']) : null,
                null !== $config['live_rooms'] ? service($config['live_rooms']) : null,
            ]);
    }
}
