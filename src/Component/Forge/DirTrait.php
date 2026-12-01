<?php
namespace Pyncer\Snyppet\Content\Component\Forge;

use Pyncer\App\Identifier as ID;
use Pyncer\Exception\InvalidArgumentException;
use Pyncer\Snyppet\Content\Table\Content\ContentMapper;
use Pyncer\Snyppet\Content\Table\Content\ContentModel;
use Pyncer\Validation\Rule\AliasRule;

use const DIRECTORY_SEPARATOR as DS;

use const Pyncer\Snyppet\Content\ALIAS_ALLOW_NUMERIC_CHARACTERS as PYNCER_SNYPPET_CONTENT_ALIAS_ALLOW_NUMERIC_CHARACTERS;
use const Pyncer\Snyppet\Content\ALIAS_ALLOW_LOWER_CASE_CHARACTERS as PYNCER_SNYPPET_CONTENT_ALIAS_ALLOW_LOWER_CASE_CHARACTERS;
use const Pyncer\Snyppet\Content\ALIAS_ALLOW_UPPER_CASE_CHARACTERS as PYNCER_SNYPPET_CONTENT_ALIAS_ALLOW_UPPER_CASE_CHARACTERS;
use const Pyncer\Snyppet\Content\ALIAS_ALLOW_UNICODE_CHARACTERS as PYNCER_SNYPPET_CONTENT_ALIAS_ALLOW_UNICODE_CHARACTERS;
use const Pyncer\Snyppet\Content\ALIAS_SEPARATOR_CHARACTERS as PYNCER_SNYPPET_CONTENT_ALIAS_SEPARATOR_CHARACTERS;
use const Pyncer\Snyppet\Content\ALIAS_REPLACEMENT_CHARACTER as PYNCER_SNYPPET_CONTENT_ALIAS_REPLACEMENT_CHARACTER;

use const Pyncer\Snyppet\Content\DIR_TYPES as PYNCER_SNYPPET_CONTENT_DIR_TYPES;

trait DirTrait
{
    protected function getParentContentDir(?string $path, array $params = []): ?ContentModel
    {
        if ($path === null) {
            return null;
        }

        $connection = $this->get(ID::DATABASE);
        $contentDataTree = $this->get(ID::content());

        if (DS !== '/') {
            $path = str_replace(DS, '/', $path);
        }

        $path = trim($path, '/');

        if ($path === '') {
            return null;
        }

        $path = explode('/', $path);

        $parentId = $params['parent_id'] ?? null;

        $mapper = new ContentMapper($connection);

        foreach ($path as $value) {
            if (!$contentDataTree->hasItemFromTypePath(
                $value,
                PYNCER_SNYPPET_CONTENT_DIR_TYPES ?? 'dir',
                $parentId,
            )) {
                $aliasRule = new AliasRule(
                    allowNumericCharacters: PYNCER_SNYPPET_CONTENT_ALIAS_ALLOW_NUMERIC_CHARACTERS,
                    allowLowerCaseCharacters: PYNCER_SNYPPET_CONTENT_ALIAS_ALLOW_LOWER_CASE_CHARACTERS,
                    allowUpperCaseCharacters: PYNCER_SNYPPET_CONTENT_ALIAS_ALLOW_UPPER_CASE_CHARACTERS,
                    allowUnicodeCharacters: PYNCER_SNYPPET_CONTENT_ALIAS_ALLOW_UNICODE_CHARACTERS,
                    separatorCharacters: PYNCER_SNYPPET_CONTENT_ALIAS_SEPARATOR_CHARACTERS,
                    replacementCharacter: PYNCER_SNYPPET_CONTENT_ALIAS_REPLACEMENT_CHARACTER,
                );

                if (!$aliasRule->isValid($value) || $value !== $aliasRule->clean($value)) {
                    throw new InvalidArgumentException(
                        'Path is invalid. ('. $path . ')'
                    );
                }

                $contentModel = new ContentModel([
                    'parent_id' => $parentId,
                    'type' => 'dir',
                    'alias' => $value,
                    'name' => $value,
                    'enabled' => true,
                ]);

                $mapper->insert($contentModel);

                $parentId = $contentModel->getId();
            } else {
                $contentModel = $contentDataTree->getItemFromTypePath(
                    $value,
                    PYNCER_SNYPPET_CONTENT_DIR_TYPES ?? 'dir',
                    $parentId,
                );
                $parentId = $contentModel->getId();
            }
        }

        return $contentModel;
    }
}
