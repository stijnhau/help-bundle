<?php

declare(strict_types=1);

namespace Stijnhau\HelpBundle\Tests\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Stijnhau\ModerationBundle\StijnhauModerationBundle;
use Stijnhau\HelpBundle\Query\HelpReader;
use Stijnhau\HelpBundle\Service\HelpAdmin;
use Stijnhau\HelpBundle\StijnhauHelpBundle;
use Stijnhau\HelpBundle\Tests\App\Entity\AuditLogEntry;
use Stijnhau\HelpBundle\Tests\App\Entity\HelpSection;
use Stijnhau\HelpBundle\Tests\App\Entity\User;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new SecurityBundle();
        yield new TwigBundle();
        yield new StijnhauModerationBundle();
        yield new StijnhauHelpBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_help_bundle_tests/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_help_bundle_tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'csrf_protection' => true,
            'form' => true,
            'translator' => ['fallbacks' => ['en']],
            'default_locale' => 'en',
            'router' => ['utf8' => true],
        ]);
        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///:memory:'],
            'orm' => ['mappings' => ['TestApp' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Entity',
                'prefix' => 'Stijnhau\HelpBundle\Tests\App\Entity',
            ]]],
        ]);
        $container->extension('security', [
            'providers' => ['users' => ['entity' => ['class' => User::class, 'property' => 'name']]],
            'firewalls' => ['main' => ['lazy' => true, 'provider' => 'users']],
        ]);
        $container->extension('twig', ['default_path' => __DIR__.'/templates']);
        $container->extension('stijnhau_moderation', [
            'user_class' => User::class,
            'audit_log' => ['entry_class' => AuditLogEntry::class],
            'enforcement' => ['enabled' => false],
        ]);
        $container->extension('stijnhau_help', [
            'section_class' => HelpSection::class,
            'locales' => ['nl'],
            'ui' => ['enabled' => true],
        ]);
        $services = $container->services();
        foreach ([HelpAdmin::class, HelpReader::class] as $id) {
            $services->alias('test.'.$id, $id)->public();
        }
        $services->set('clock', MockClock::class)->args(['2026-01-01 12:00:00'])->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('routing.controllers');
        $routes->import('@StijnhauHelpBundle/config/routes.php')->prefix('/help', false);
        $routes->import('@StijnhauHelpBundle/config/routes_admin.php')->prefix('/admin/help', false);
    }
}
