<?php
namespace Pyncer\Snyppet\Content\Table\Content\Media;

use Pyncer\Snyppet\Content\Table\Content\Media\FilterMapper;
use Pyncer\Data\Validation\AbstractValidator;
use Pyncer\Database\ConnectionInterface;
use Pyncer\Validation\Rule\IdRule;
use Pyncer\Validation\Rule\IntRule;
use Pyncer\Validation\Rule\EnumRule;
use Pyncer\Validation\Rule\StringRule;
use Pyncer\Validation\Rule\RequiredRule;

class FilterValidator extends AbstractValidator
{
    public function __construct(ConnectionInterface $connection)
    {
        parent::__construct($connection);

        $this->addRules(
            'filter_id',
            new RequiredRule(IntRule::EMPTY),
            new IntRule(
                minValue: 0,
            ),
            new IdRule(
                mapper: new FilterMapper($this->getConnection()),
            ),
        );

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
            'width',
            new RequiredRule(IntRule::EMPTY),
            new IntRule(
               minValue: 1,
            ),
        );

        $this->addRules(
            'height',
            new RequiredRule(IntRule::EMPTY),
            new IntRule(
               minValue: 1,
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
