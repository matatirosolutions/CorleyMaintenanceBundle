<?php
namespace Corley\MaintenanceBundle\DependencyInjection;

use Corley\MaintenanceBundle\Command\DumpApacheConfCommand;
use Corley\MaintenanceBundle\Command\DumpNginxConfCommand;
use Corley\MaintenanceBundle\Command\MaintenanceCommand;
use Corley\MaintenanceBundle\Command\SoftMaintenanceCommand;
use Corley\MaintenanceBundle\Listener\SoftLockListener;
use Corley\MaintenanceBundle\Maintenance\Runner;
use Corley\MaintenanceBundle\Maintenance\Strategy\CopyStrategy;
use Corley\MaintenanceBundle\Maintenance\Strategy\SymlinkStrategy;
use Corley\MaintenanceBundle\Maintenance\Strategy\TouchStrategy;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\DependencyInjection\Extension;

class CorleyMaintenanceExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $container->setParameter('maintenance.page', $config['page']);
        $container->setParameter('maintenance.web', $config['web']);
        $container->setParameter('maintenance.symlink', $config['symlink']);
        $container->setParameter('maintenance.hard_lock', $config['hard_lock']);
        $container->setParameter('maintenance.soft_lock', $config['soft_lock']);
        $container->setParameter('maintenance.white_paths', $config['whitelist']['paths']);
        $container->setParameter('maintenance.white_ips', $config['whitelist']['ips']);

        if ($config['symlink']) {
            $container->setAlias('corley_maintenance.strategy', 'corley_maintenance.strategy.symlink');
        } else {
            $container->setAlias('corley_maintenance.strategy', 'corley_maintenance.strategy.copy');
        }

        $container->register('corley_maintenance.strategy.symlink', SymlinkStrategy::class);
        $container->register('corley_maintenance.strategy.copy', CopyStrategy::class);
        $container->register('corley_maintenance.strategy.touch', TouchStrategy::class);

        $container->register('corley_maintenance.runner', Runner::class)
            ->addArgument('%maintenance.web%')
            ->addArgument('%maintenance.page%')
            ->addMethodCall('setStrategy', [new Reference('corley_maintenance.strategy')])
            ->addMethodCall('setActiveLinkName', ['%maintenance.hard_lock%']);

        $container->register('corley_maintenance.runner_soft_lock', Runner::class)
            ->addArgument('%maintenance.web%')
            ->addArgument('%maintenance.page%')
            ->addMethodCall('setStrategy', [new Reference('corley_maintenance.strategy.touch')])
            ->addMethodCall('setActiveLinkName', ['%maintenance.soft_lock%']);

        $container->register('corley_maintenance.command.maintenance_command', MaintenanceCommand::class)
            ->addArgument(new Reference('corley_maintenance.runner'))
            ->addTag('console.command');

        $container->register('corley_maintenance.command.soft_maintenance_command', SoftMaintenanceCommand::class)
            ->addArgument(new Reference('corley_maintenance.runner_soft_lock'))
            ->addTag('console.command');

        $container->register('corley_maintenance.command.dump_apache_command', DumpApacheConfCommand::class)
            ->addArgument('%maintenance.hard_lock%')
            ->addTag('console.command');

        $container->register('corley_maintenance.command.dump_nginx_command', DumpNginxConfCommand::class)
            ->addArgument('%maintenance.hard_lock%')
            ->addTag('console.command');

        $container->register('corley_maintenance.soft_lock', SoftLockListener::class)
            ->addArgument('%maintenance.page%')
            ->addArgument('%maintenance.web%/%maintenance.soft_lock%')
            ->addArgument('%maintenance.white_paths%')
            ->addArgument('%maintenance.white_ips%')
            ->addMethodCall('setRequestStack', [new Reference('request_stack')])
            ->addTag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'onKernelRequest', 'priority' => 255]);
    }
}
