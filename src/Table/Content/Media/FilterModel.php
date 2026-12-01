<?php
namespace Pyncer\Snyppet\Content\Table\Content\Media;

use Pyncer\Data\Model\AbstractModel;
use Pyncer\Snyppet\Content\MediaType;
use Pyncer\Snyppet\Content\Media\Fit;
use Pyncer\Snyppet\Content\Media\Scale;
use Pyncer\Snyppet\Content\Media\CropX;
use Pyncer\Snyppet\Content\Media\CropY;

class FilterModel extends AbstractModel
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

    public function getType(): ?MediaType
    {
        $value = $this->get('type');

        if ($value === null) {
            return null;
        }

        return MediaType::from($value);
    }
    public function setType(null|string|MediaType $value): static
    {
        if ($value instanceof MediaType) {
            $value = $value->value;
        }

        $this->set('type', $this->nullify($value));
        return $this;
    }

    public function getFit(): Fit
    {
        $value = $this->get('fit');
        return Fit::from($value);
    }
    public function setFit(string|Fit $value): static
    {
        if ($value instanceof Fit) {
            $value = $value->value;
        }

        $this->set('fit', $value);
        return $this;
    }

    public function getScale(): Scale
    {
        $value = $this->get('scale');
        return Scale::from($value);
    }
    public function setScale(string|Scale $value): static
    {
        if ($value instanceof Scale) {
            $value = $value->value;
        }

        $this->set('scale', $value);
        return $this;
    }

    public function getCropX(): CropX
    {
        $value = $this->get('crop_x');
        return CropX::from($value);
    }
    public function setCropX(string|CropX $value): static
    {
        if ($value instanceof CropX) {
            $value = $value->value;
        }

        $this->set('crop_x', $value);
        return $this;
    }

    public function getCropY(): CropY
    {
        $value = $this->get('crop_y');
        return CropY::from($value);
    }
    public function setCropY(string $value): static
    {
        if ($value instanceof CropY) {
            $value = $value->value;
        }

        $this->set('crop_y', $value);
        return $this;
    }

    public function getBackgroundColor(): ?string
    {
        return $this->get('background_color');
    }
    public function setBackgroundColor(?string $value): static
    {
        $this->set('background_color', $this->nullify($value));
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
            'alias' => '',
            'name' => '',
            'type' => null,
            'fit' => 'inside',
            'scale' => 'down',
            'crop_x' => null,
            'crop_y' => null,
            'background_color' => null,
            'params' => null,
        ];
    }
}
