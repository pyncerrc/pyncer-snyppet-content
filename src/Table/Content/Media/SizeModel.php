<?php
namespace Pyncer\Snyppet\Content\Table\Content\Media;

use Pyncer\Data\Model\AbstractModel;

class SizeModel extends AbstractModel
{
    public function getFilterId(): int
    {
        return $this->get('filter_id');
    }
    public function setFilterId(int $value): static
    {
        $this->set('filter_id', $value);
        return $this;
    }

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

    public function getWidth(): int
    {
        return $this->get('width');
    }
    public function setWidth(int $value): static
    {
        $this->set('width', $value);
        return $this;
    }

    public function getHeight(): int
    {
        return $this->get('height');
    }
    public function setHeight(int $value): static
    {
        $this->set('height', $value);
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

    public static function getDefaultData(): array
    {
        return [
            'id' => 0,
            'filter_id' => 0,
            'alias' => '',
            'name' => '',
            'width' => 0,
            'height' => 0,
            'params' => null,
        ];
    }
}
