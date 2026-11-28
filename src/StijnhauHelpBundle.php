<?php

declare(strict_types=1);

namespace Stijnhau\HelpBundle;

use Psr\Container\ContainerInterface as PsrContainerInterface;
use Stijnhau\ModerationBundle\Service\AuditLog;
use Stijnhau\ModerationBundle\StijnhauModerationBundle;
use Stijnhau\HelpBundle\Controller\AdminHelpController;
use Stijnhau\HelpBundle\Controller\HelpController;
use Stijnhau\HelpBundle\Model\AbstractHelpSection;
use Stijnhau\HelpBundle\Query\HelpReader;
use Stijnhau\HelpBundle\Service\HelpAdmin;
use Stijnhau\HelpBundle\Service\RichTextSanitizer;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Needs stijnhau/moderation-bundle registered and configured: only its
 * admins may edit the help, and changes go in its audit log.
 *
 * stijnhau_help:
 *     section_class: App\Entity\HelpSection   # extends AbstractHelpSection
 *     body_max_length: 50000
 *     sanitizer: ~                          # an HtmlSanitizerInterface service id; default: safe elements
 *     locales: [fr, nl]                     # translations a section may have
 *     audit_log: true
 *     actions:                              # what the audit log calls them
 *         created: help.created
 *         updated: help.updated
 *         moved: help.moved
 *         deleted: help.deleted
 *     ui:
 *         enabled: false                    # the Twig pages
 *         admin_role: ROLE_ADMIN
 */
final class StijnhauHelpBundle extends AbstractBundle
{
    protected string $extensionAlias = 'stijnhau_help';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('section_class')->isRequired()->cannotBeEmpty()->end()
                ->integerNode('body_max_length')->defaultValue(50000)->min(1)->end()
                ->scalarNode('sanitizer')->defaultNull()->end()
                ->arrayNode('locales')->scalarPrototype()->end()->end()
                ->booleanNode('audit_log')->defaultTrue()->end()
                ->arrayNode('actions')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode(HelpAdmin::CREATED)->defaultValue('help.created')->end()
                        ->scalarNode(HelpAdmin::UPDATED)->defaultValue('help.updated')->end()
                        ->scalarNode(HelpAdmin::MOVED)->defaultValue('help.moved')->end()
                        ->scalarNode(HelpAdmin::DELETED)->defaultValue('help.deleted')->end()
                    ->end()
                ->end()
                ->arrayNode('ui')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('admin_role')->defaultValue('ROLE_ADMIN')->end()
                    ->end()
                ->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->prependExtensionConfig('doctrine', ['orm' => ['mappings' => [
            'StijnhauHelpBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Model',
                'prefix' => 'Stijnhau\HelpBundle\Model',
            ],
        ]]]);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!\in_array(StijnhauModerationBundle::class, $builder->getParameter('kernel.bundles'), true)) {
            throw new \LogicException('StijnhauHelpBundle needs StijnhauModerationBundle (stijnhau/moderation-bundle) registered and configured.');
        }
        if (class_exists($config['section_class']) && !is_subclass_of($config['section_class'], AbstractHelpSection::class)) {
            throw new \InvalidArgumentException(\sprintf('stijnhau_help.section_class (%s) must extend %s.', $config['section_class'], AbstractHelpSection::class));
        }

        $services = $container->services()->defaults()->private();

        $services->set('stijnhau_help.sanitizer', RichTextSanitizer::class)
            ->args([null !== $config['sanitizer'] ? service($config['sanitizer']) : null]);

        $services->set(HelpReader::class)
            ->args([service('doctrine.orm.entity_manager'), $config['section_class']]);

        $services->set(HelpAdmin::class)
            ->args([
                service('doctrine.orm.entity_manager'),
                service('clock'),
                service('stijnhau_help.sanitizer'),
                service(HelpReader::class),
                $config['audit_log'] ? service(AuditLog::class)->nullOnInvalid() : null,
                $config['section_class'],
                $config['body_max_length'],
                array_values($config['locales']),
                $config['actions'],
                service('event_dispatcher')->nullOnInvalid(),
            ]);

        if ($config['ui']['enabled']) {
            // Not autoconfigured: that would tag them `routing.controller` and put the pages
            // on an app's `routing.controllers` import, unprefixed.
            $services->set(HelpController::class)
                ->args([service(HelpReader::class)])
                ->tag('controller.service_arguments')
                ->tag('container.service_subscriber')
                ->call('setContainer', [service(PsrContainerInterface::class)]);
            $services->set(AdminHelpController::class)
                ->args([service(HelpReader::class), service(HelpAdmin::class), service('translator'), $config['ui']['admin_role']])
                ->tag('controller.service_arguments')
                ->tag('container.service_subscriber')
                ->call('setContainer', [service(PsrContainerInterface::class)]);
        }
    }
}
