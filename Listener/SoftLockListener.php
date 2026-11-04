<?php
namespace Corley\MaintenanceBundle\Listener;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;

class SoftLockListener
{
    private $requestStack;
    private $maintenancePage;
    private $lock;

    private $whitePaths;
    private $whiteIps;

    public function __construct($maintenancePage, $maintenanceLock, array $whitePaths, array $whiteIps)
    {
        $this->maintenancePage = $maintenancePage;
        $this->lock = file_exists($maintenanceLock);
        $this->whiteIps = $whiteIps;

        array_walk($whitePaths, function(&$elem) {
            $elem = "/" . str_replace("/", "\\/", $elem) . "/";
        });

        $this->whitePaths = array_replace(array("/^\/_/"), $whitePaths);
    }

    public function setRequestStack($requestStack): void
    {
        $this->requestStack = $requestStack;
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if ($this->isUnderMaintenance()) {
            $response = new Response();
            $response->setStatusCode(503);
            $response->setContent(file_get_contents($this->maintenancePage));

            $event->setResponse($response);
            $event->stopPropagation();
        }
    }

    private function isUnderMaintenance(): bool
    {
        $path = $this->requestStack->getCurrentRequest()->getPathInfo();
        return ($this->lock && $this->isIpNotAuthorized() && $this->isPathUnderMaintenance($path));
    }

    private function isIpNotAuthorized(): bool
    {
        $currentIp = $this->requestStack->getCurrentRequest()->getClientIp();
        foreach ($this->whiteIps as $allowedIp) {
            if ($currentIp == $allowedIp) {
                return false;
            }
        }

        return true;
    }

    private function isPathUnderMaintenance($path): bool
    {
        foreach ($this->whitePaths as $pattern) {
            if (preg_match($pattern, $path)) {
                return false;
            }
        }

        return true;
    }
}
