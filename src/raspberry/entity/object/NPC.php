<?php

declare(strict_types=1);

namespace raspberry\entity\object;

use InvalidArgumentException;

use raspberry\entity\Entity;
use raspberry\entity\EntityIds;
use raspberry\math\Vector3;
use raspberry\network\mcpe\protocol\types\EntityMetadata;
use raspberry\world\World;

use function array_is_list;
use function count;
use function is_string;
use function trim;

class NPC extends Entity{

    private string $nameTag;

    private string $dialogue;

    /**
     * @var list<string>
     */
    private array $buttons;

    /**
     * @param list<string> $buttons
     */
    public function __construct(World $world, Vector3 $position, string $nameTag, string $dialogue, array $buttons = []){
        $this->nameTag = $nameTag;
        $this->dialogue = $dialogue;
        $this->buttons = $buttons;

        if(!array_is_list($buttons) || count($buttons) > 6){
            throw new InvalidArgumentException("Supply a list of up to six NPC buttons");
        }

        foreach($buttons as $button){
            if(!is_string($button) || trim($button) === ""){
                throw new InvalidArgumentException("NPC buttons need a label");
            }
        }

        parent::__construct($world, $position);
    }

    public function getNetworkTypeId() : string{
        return EntityIds::NPC;
    }

    public function getNameTag() : string{
        return $this->nameTag;
    }

    public function getDialogue() : string{
        return $this->dialogue;
    }

    /**
     * @return list<string>
     */
    public function getButtons() : array{
        return $this->buttons;
    }

    public function getWidth() : float{
        return 0.6;
    }

    public function getHeight() : float{
        return 2.1;
    }

    public function createMetadata() : EntityMetadata{
        $metadata = new EntityMetadata();
        $metadata->setFlag(EntityMetadata::FLAG_SHOW_NAME);
        $metadata->setFlag(EntityMetadata::FLAG_HAS_COLLISION);
        $metadata->setLong(EntityMetadata::KEY_FLAGS_TWO, 0);
        $metadata->setInt(EntityMetadata::KEY_VARIANT, 0);
        $metadata->setString(EntityMetadata::KEY_NAME, $this->nameTag);
        $metadata->setString(EntityMetadata::KEY_NPC_DATA, '{"skin_list":[{"variant":0}]}');
        $metadata->setFloat(EntityMetadata::KEY_SCALE, 1.0);
        $metadata->setFloat(EntityMetadata::KEY_WIDTH, $this->getWidth());
        $metadata->setFloat(EntityMetadata::KEY_HEIGHT, $this->getHeight());
        return $metadata;
    }
}