<?php

declare(strict_types=1);

namespace Switon\Di\Event;

use JsonSerializable;
use Switon\Core\InjectorInterface;
use Switon\Core\SenderAwareInterface;

/**
 * Reports a named ID selected by the injector before lookup. Resolution can still fail.
 *
 * Log category: <code>switon.di.factory.object.injected</code>
 *
 * @see \Switon\Di\Injector
 */
class FactoryObjectInjected implements JsonSerializable, SenderAwareInterface
{
    public function __construct(public InjectorInterface $sender, public string $type, public string $name, public string $id)
    {

    }

    public function getSender(): InjectorInterface
    {
        return $this->sender;
    }

    /**
     * @return array{type: string, name: string, id: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'type' => $this->type,
            'name' => $this->name,
            'id' => $this->id
        ];
    }
}
