<?php
namespace Pyncer\Snyppet\Content\Table\Content\Media;

use Pyncer\Data\Validation\AbstractValidator;
use Pyncer\Database\ConnectionInterface;
use Pyncer\Validation\Rule\EnumRule;
use Pyncer\Validation\Rule\StringRule;
use Pyncer\Validation\Rule\RequiredRule;

class FilterValidator extends AbstractValidator
{
    public function __construct(ConnectionInterface $connection)
    {
        parent::__construct($connection);

        $this->addRules(
            'alias',
            new RequiredRule(),
            new StringRule(
                maxLength: 50,
            ),
        );

        $this->addRules(
            'name',
            new RequiredRule(),
            new StringRule(
                maxLength: 50,
            ),
        );

        $this->addRules(
            'type',
            new StringRule(
                maxLength: 250,
                allowNull: true,
            ),
        );

        $this->addRules(
            'fit',
            new RequiredRule(),
            new EnumRule(
                values: ['inside', 'outside', 'fill'],
            ),
        );

        $this->addRules(
            'scale',
            new RequiredRule(),
            new EnumRule(
                values: ['down', 'up', 'any'],
            ),
        );

        $this->addRules(
            'crop_x',
            new EnumRule(
                values: ['left', 'center', 'right'],
                allowNull: true,
            ),
        );

        $this->addRules(
            'crop_y',
            new EnumRule(
                values: ['top', 'center', 'bottom'],
                allowNull: true,
            ),
        );

        $this->addRules(
            'background_color',
            new StringRule(
                maxLength: 7,
                allowNull: true,
            ),
        );

        $this->addRules(
            'params',
            new StringRule(
                maxLength: 16000,
                allowNull: true,
            ),
        );
    }
}
