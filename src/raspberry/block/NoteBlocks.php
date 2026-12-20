<?php

declare(strict_types=1);

namespace raspberry\block;

use raspberry\block\entity\NoteBlock;

use raspberry\network\mcpe\protocol\BlockEventPacket;
use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\world\World;

use RuntimeException;
use UnexpectedValueException;

use function dirname;
use function file_get_contents;
use function is_array;
use function json_decode;
use function preg_match;
use function str_contains;
use function str_starts_with;

use const JSON_THROW_ON_ERROR;

class NoteBlocks{

    public const int HARP = 0;
    public const int BASS_DRUM = 1;
    public const int SNARE = 2;
    public const int HAT = 3;
    public const int BASS = 4;
    public const int FLUTE = 5;
    public const int BELL = 6;
    public const int GUITAR = 7;
    public const int CHIME = 8;
    public const int XYLOPHONE = 9;
    public const int IRON_XYLOPHONE = 10;
    public const int COW_BELL = 11;
    public const int DIDGERIDOO = 12;
    public const int BIT = 13;
    public const int BANJO = 14;
    public const int PLING = 15;
    public const int TRUMPET = 16;
    public const int TRUMPET_EXPOSED = 17;
    public const int TRUMPET_WEATHERED = 18;
    public const int TRUMPET_OXIDIZED = 19;
    public const int ZOMBIE = 20;
    public const int SKELETON = 21;
    public const int CREEPER = 22;
    public const int DRAGON = 23;
    public const int WITHER_SKELETON = 24;
    public const int PIGLIN = 25;

    private const int HEAD_SOUND_NOTE = 9;

    private const array HEADS = [
        BlockIds::ZOMBIE_HEAD => self::ZOMBIE,
        BlockIds::SKELETON_SKULL => self::SKELETON,
        BlockIds::CREEPER_HEAD => self::CREEPER,
        BlockIds::DRAGON_HEAD => self::DRAGON,
        BlockIds::WITHER_SKELETON_SKULL => self::WITHER_SKELETON,
        BlockIds::PIGLIN_HEAD => self::PIGLIN
    ];

    private const string HAT_BLOCKS = '/glass(_pane)?$/D';

    private const string WOOL = '/_wool$/D';

    private const string NOT_DRUM = '/copper|iron|gold|netherite|anvil|chain|lantern|hopper|cauldron|rail|_bars$|bell$/';

    /** @var array<string, int>|null */
    private static ?array $vanillaInstruments = null;

    private function __construct(){
    }

    public static function getEntity(World $world, int $x, int $y, int $z) : NoteBlock{
        $entity = $world->getBlockEntity($x, $y, $z);

        if(!$entity instanceof NoteBlock){
            $entity = new NoteBlock($x, $y, $z);
            $world->addBlockEntity($entity);
        }

        return $entity;
    }

    public static function tune(World $world, int $x, int $y, int $z) : void{
        $entity = self::getEntity($world, $x, $y, $z);
        $entity->setNote(($entity->getNote() + 1) % (NoteBlock::MAX_NOTE + 1));
        self::play($world, $x, $y, $z);
    }

    public static function updatePower(World $world, int $x, int $y, int $z, bool $powered) : void{
        $entity = self::getEntity($world, $x, $y, $z);

        if($entity->isPowered() === $powered){
            return;
        }

        $entity->setPowered($powered);

        if($powered){
            self::play($world, $x, $y, $z);
        }
    }

    public static function play(World $world, int $x, int $y, int $z) : void{
        $above = $world->getBlock($x, $y + 1, $z)->getName();
        $head = self::HEADS[$above] ?? null;

        if($head === null && $above !== BlockIds::AIR){
            return;
        }

        $instrument = $head ?? self::getInstrument($world->getBlock($x, $y - 1, $z));
        $note = self::getEntity($world, $x, $y, $z)->getNote();
        //Head sounds use a fixed sound-event pitch while the block event keeps the tuned note.
        $soundNote = $head === null ? $note : self::HEAD_SOUND_NOTE;

        $world->broadcastPacket($x, $z, BlockEventPacket::create($x, $y, $z, $instrument, $note));
        $world->broadcastPacket($x, $z, LevelSoundEventPacket::create(LevelSoundEvent::NOTE, $x, $y, $z, ($instrument << 8) | $soundNote));
    }

    public static function getInstrument(BlockState $below) : int{
        $name = $below->getName();

        if(str_starts_with($name, "minecraft:")){
            self::$vanillaInstruments ??= self::loadVanillaInstruments();
            return self::$vanillaInstruments[$name] ?? self::HARP;
        }

        $tool = BlockBreakInfo::get($name)->getTool();

        return match(true){
            preg_match(self::HAT_BLOCKS, $name) === 1 => self::HAT,
            preg_match(self::WOOL, $name) === 1 => self::GUITAR,
            $tool === "axe" && !str_contains($name, "pumpkin") && !str_contains($name, "melon") => self::BASS,
            $tool === "pickaxe" && preg_match(self::NOT_DRUM, $name) !== 1 => self::BASS_DRUM,
            default => self::HARP
        };
    }

    /**
     * @return array<string, int>
     */
    private static function loadVanillaInstruments() : array{
        $path = dirname(__DIR__, 3) . "/resources/vanilla/note_block_instruments.json";
        $contents = @file_get_contents($path);

        if($contents === false){
            throw new RuntimeException("Cannot read note block instruments: {$path}");
        }

        $groups = json_decode($contents, true, flags: JSON_THROW_ON_ERROR)["instruments"] ?? null;

        if(!is_array($groups)){
            throw new UnexpectedValueException("Note block instruments have an invalid layout");
        }

        $instruments = [];

        foreach($groups as $instrument => $families){
            foreach($families as $family){
                foreach($family["blocks"] as $name){
                    foreach($family["suffixes"] ?? [""] as $suffix){
                        $instruments["minecraft:" . $name . $suffix] = (int) $instrument;
                    }
                }
            }
        }

        return $instruments;
    }
}