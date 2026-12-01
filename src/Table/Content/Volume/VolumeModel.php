<?php
namespace Pyncer\Snyppet\Content\Table\Content\Volume;

use Pyncer\Data\Model\AbstractModel;

class VolumeModel extends AbstractModel
{
    public function getAlias(): string
    {
        return $this->get('alias');
    }
    public function setAlias(string $value): static
    {
        $this->set('alias', $value);
        return $this;
    }

    public function getName(): string
    {
        return $this->get('name');
    }
    public function setName(string $value): static
    {
        $this->set('name', $value);
        return $this;
    }

    public function getVolume(): string
    {
        return $this->get('volume');
    }
    public function setVolume(string $value): static
    {
        $this->set('volume', $value);
        return $this;
    }

    public function getParams(): ?array
    {
        $value = $this->get('params');

        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return $value;
    }
    public function setParams(null|string|array $value): static
    {
        if (is_array($value)) {
            $value = json_encode($value);
        }

        $this->set('params', $this->nullify($value));
        return $this;
    }

    public function getEnabled(): bool
    {
        return $this->get('enabled');
    }
    public function setEnabled(bool $value): static
    {
        $this->set('enabled', $value);
        return $this;
    }

    public static function getDefaultData(): array
    {
        return [
            'id' => 0,
            'alias' => '',
            'name' => '',
            'volume' => '',
            'params' => null,
            'enabled' => false,
        ];
    }
}
