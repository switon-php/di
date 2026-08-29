<?php

declare(strict_types=1);

namespace Switon\Di\Event;

use JsonSerializable;
use Switon\Core\ContainerInterface;
use Switon\Core\SenderAwareInterface;

use function get_class;

/**
 * Reports singleton creation when the PSR dispatcher is already cached. Cached reads and alias forwarding emit no event of their own.
 *
 * Log category: `switon.di.singleton.created`
 *
 * @see \Switon\Di\Container
 */
class SingletonCreated implements JsonSerializable, SenderAwareInterface
{
    /** @param array<string, mixed> $definitions */
    public function __construct(
        public ContainerInterface $sender,
        public string $id,
        public object $instance,
        public array $definitions
    ) {

    }

    public function getSender(): ContainerInterface
    {
        return $this->sender;
    }

    /**
     * @return array{id: string, instance: class-string}
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'instance' => get_class($this->instance),
        ];
    }
}
