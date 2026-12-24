<?php

declare(strict_types=1);

namespace Yiisoft\Yii\Console;

use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final class SymfonyEventDispatcher implements EventDispatcherInterface
{
    public function __construct(private PsrEventDispatcherInterface $dispatcher) {}

    /**
     * Dispatches an event to all registered listeners.
     *
     * @template T of object
     *
     * @param T $event
     *
     * @return T
     */
    public function dispatch(object $event, ?string $eventName = null): object
    {
        /** @var T */
        return $this->dispatcher->dispatch($event);
    }
}
