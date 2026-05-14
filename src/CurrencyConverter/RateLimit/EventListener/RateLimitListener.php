<?php

declare(strict_types=1);

namespace App\CurrencyConverter\RateLimit\EventListener;

use App\CurrencyConverter\RateLimit\Attribute\RateLimit;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactory;

class RateLimitListener implements EventSubscriberInterface
{
    public function __construct(
        private readonly RateLimiterFactory $apiEndpointLimiter,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::CONTROLLER => 'onController'];
    }

    public function onController(ControllerEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        if (!$this->hasRateLimitAttribute($event->getController())) {
            return;
        }

        $request = $event->getRequest();

        // Separate bucket per (IP, route) so each endpoint has its own 30 req/min counter.
        $ip    = $request->getClientIp() ?? 'unknown';
        $route = $request->attributes->get('_route', 'unknown');
        $key   = hash('sha256', $ip . '|' . $route);

        $limiter = $this->apiEndpointLimiter->create($key);
        $limit   = $limiter->consume(1);

        if ($limit->isAccepted()) {
            return;
        }

        $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());

        $event->setController(
            static function () use ($limit, $retryAfter): JsonResponse {
                return new JsonResponse(
                    [
                        'error'       => 'Too many requests.',
                        'retry_after' => $retryAfter,
                    ],
                    Response::HTTP_TOO_MANY_REQUESTS,
                    [
                        'Retry-After'           => (string) $retryAfter,
                        'X-RateLimit-Limit'     => (string) $limit->getLimit(),
                        'X-RateLimit-Remaining' => (string) $limit->getRemainingTokens(),
                        'X-RateLimit-Reset'     => (string) $limit->getRetryAfter()->getTimestamp(),
                    ],
                );
            }
        );
    }

    private function hasRateLimitAttribute(mixed $controller): bool
    {
        if (!is_array($controller) || !isset($controller[0], $controller[1])) {
            return false;
        }

        try {
            $attributes = (new \ReflectionMethod($controller[0], $controller[1]))
                ->getAttributes(RateLimit::class);

            return $attributes !== [];
        } catch (\ReflectionException) {
            return false;
        }
    }
}
