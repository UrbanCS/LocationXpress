<?php
defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Dispatcher\DispatcherInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;

return new class implements ServiceProviderInterface {
    public function register(Container $container): void {
        $container->set(ComponentInterface::class, static fn() => new class implements ComponentInterface {
            public function getDispatcher(CMSApplicationInterface $application): DispatcherInterface {
                return new class($application) implements DispatcherInterface {
                    public function __construct(private CMSApplicationInterface $app) {}
                    public function dispatch(): void {
                        $admin = $this->app->isClient('administrator');
                        $user = $this->app->getIdentity();
                        if ($admin && (!$user->id || !$user->authorise('core.manage', 'com_locationxpress'))) {
                            throw new RuntimeException('Accès refusé',403);
                        }
                        require_once dirname(__DIR__).'/lib/http.php';
                        while (ob_get_level() > 0 && ob_end_clean()) {}
                        \LX\serve(dirname(JPATH_ROOT).'/lx-data', Uri::root(true).'/', $admin,
                            Session::getFormToken(), $admin ? $user->name : '',
                            $admin && $user->authorise('core.admin'), Uri::root());
                        $this->app->close();
                    }
                };
            }
        });
    }
};
