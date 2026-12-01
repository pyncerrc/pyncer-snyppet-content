<?php
namespace Pyncer\Snyppet\Content\Volume;

use Pyncer\Snyppet\Content\Volume\VolumeInterface;
use Pyncer\Exception\InvalidArgumentException;
use Pyncer\Utility\AbstractDriver;
use Stringable;

final class Driver extends AbstractDriver
{
    public function __construct(
        string $name,
        array $params = []
    ) {
        parent::__construct($name, $params);
    }

    protected function getType(): string
    {
        return 'volume';
    }

    protected function getClass(): string
    {
        return '\Pyncer\Snyppet\Content\Volume\Driver\\' . $this->getName() . '\Volume';
    }

    public function getVolume(int $id, string $alias): VolumeInterface
    {
        $class = $this->getClass();

        /** @var ConnectionInterface **/
        return new $class($id, $alias, $this);
    }
}
