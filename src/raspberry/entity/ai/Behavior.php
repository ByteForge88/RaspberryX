<?php

declare(strict_types=1);

namespace raspberry\entity\ai;

use function crc32;
use function pack;

class Behavior{

    private const int FLOAT = 1;
    private const int PANIC = 2;
    private const int BREED = 3;
    private const int TEMPT = 4;
    private const int FOLLOW_PARENT = 5;
    private const int RANDOM_STROLL = 6;
    private const int LOOK_AT_PLAYER = 7;
    private const int RANDOM_LOOK_AROUND = 8;
    private const int EAT_BLOCK = 9;
    private const int NEAREST_ATTACKABLE_TARGET = 10;
    private const int HURT_BY_TARGET = 11;
    private const int MELEE_ATTACK = 12;
    private const int LEAP_AT_TARGET = 13;
    private const int SWELL = 14;
    private const int RANGED_BOW_ATTACK = 15;
    private const int RANGED_ATTACK = 16;
    private const int SLIME_ATTACK = 17;
    private const int SLIME_RANDOM_DIRECTION = 18;
    private const int NEAREST_MONSTER = 19;
    private const int NEAREST_PLAYER_OR_MOB = 20;
    private const int FLEE_SUN = 21;
    private const int FLOAT_WANDER = 22;
    private const int SWIM_WANDER = 23;
    private const int FLYING_TARGET = 24;
    private const int FIREBALL_ATTACK = 25;

    private const float ONLY_IN_DARK = 1.0;
    private const float IN_WATER_BY_DAY = 2.0;

    private int $type;

    private int $priority;

    /** @var array{float, float, float, float, float, float} */
    private array $params;

    private function __construct(int $type, int $priority, float $first = 0.0, float $second = 0.0, float $third = 0.0, float $fourth = 0.0, float $fifth = 0.0, float $sixth = 0.0){
        $this->type = $type;
        $this->priority = $priority;
        $this->params = [$first, $second, $third, $fourth, $fifth, $sixth];
    }

    /** swims up instead of sinking */
    public static function float(int $priority) : self{
        return new self(self::FLOAT, $priority);
    }

    /** picks a nearby point in open air and flies to it */
    public static function floatWander(int $priority, int $minTicks, int $maxTicks, int $minY, int $maxY) : self{
        return new self(self::FLOAT_WANDER, $priority, (float) $minTicks, (float) $maxTicks, (float) $minY, (float) $maxY);
    }

    public static function swimWander(int $priority, float $speed) : self{
        return new self(self::SWIM_WANDER, $priority, $speed);
    }

    /** runs after being hurt, or while burning */
    public static function panic(int $priority, float $speed) : self{
        return new self(self::PANIC, $priority, $speed);
    }

    /** seeks shade or water when burning in daylight */
    public static function fleeSun(int $priority, float $speed) : self{
        return new self(self::FLEE_SUN, $priority, $speed);
    }

    /** goes to another of its kind when both are in love */
    public static function breed(int $priority, float $speed) : self{
        return new self(self::BREED, $priority, $speed);
    }

    /**
     * @param list<string> $items
     */
    public static function tempt(int $priority, float $speed, array $items) : self{
        return new self(self::TEMPT, $priority, $speed, (float) TemptItems::group($items));
    }

    /** babies stay near an adult */
    public static function followParent(int $priority, float $speed) : self{
        return new self(self::FOLLOW_PARENT, $priority, $speed);
    }

    /** wanders off now and then, once in $interval ticks on average */
    public static function randomStroll(int $priority, float $speed, int $interval = 120) : self{
        return new self(self::RANDOM_STROLL, $priority, $speed, (float) $interval);
    }

    public static function lookAtPlayer(int $priority, float $distance = 6.0, float $probability = 0.02) : self{
        return new self(self::LOOK_AT_PLAYER, $priority, $distance, $probability);
    }

    public static function randomLookAround(int $priority) : self{
        return new self(self::RANDOM_LOOK_AROUND, $priority);
    }

    /** eats the grass it stands on, the chances are per tick */
    public static function eatBlock(int $priority, float $adultChance = 0.001, float $babyChance = 0.02) : self{
        return new self(self::EAT_BLOCK, $priority, $adultChance, $babyChance);
    }

    /**
     * Goes after the nearest player within $followRange, seen first when $mustSee. Looks once in
     * $interval ticks on average. Pass $alsoTarget to include a mob type in the same search.
     */
    public static function nearestAttackableTarget(int $priority, float $followRange, bool $mustSee = true, int $interval = 10, bool $onlyInDark = false, bool $inWaterByDay = false, ?string $alsoTarget = null) : self{
        $mode = $onlyInDark ? self::ONLY_IN_DARK : ($inWaterByDay ? self::IN_WATER_BY_DAY : 0.0);

        if($alsoTarget === null){
            return new self(self::NEAREST_ATTACKABLE_TARGET, $priority, $followRange, $mustSee ? 1.0 : 0.0, (float) $interval, $mode);
        }

        $kind = crc32($alsoTarget);
        return new self(self::NEAREST_PLAYER_OR_MOB, $priority, $followRange, $mustSee ? 1.0 : 0.0, (float) $interval, $mode, (float) ($kind >> 16), (float) ($kind & 0xffff));
    }

    /** goes after whoever hurt it */
    public static function hurtByTarget(int $priority, float $followRange, bool $mustSee = true) : self{
        return new self(self::HURT_BY_TARGET, $priority, $followRange, $mustSee ? 1.0 : 0.0);
    }

    /**
     * Walks up to its target and hits it once a second. Without $followUnseen it stops chasing
     * when it loses sight of it.
     */
    public static function nearestAttackableMob(int $priority, string $type, float $range, bool $mustSee = true, int $interval = 10) : self{
        $kind = crc32($type);
        return new self(self::NEAREST_ATTACKABLE_TARGET, $priority, $range, $mustSee ? 1.0 : 0.0, (float) $interval, 0.0, (float) ($kind >> 16), (float) ($kind & 0xffff));
    }

    public static function nearestMonster(int $priority, float $range) : self{
        return new self(self::NEAREST_MONSTER, $priority, $range, 1.0);
    }

    public static function meleeAttack(int $priority, float $speed, bool $followUnseen = false, bool $givesUpInLight = false, float $maxRange = 0.0) : self{
        return new self(self::MELEE_ATTACK, $priority, $speed, $followUnseen ? 1.0 : 0.0, $givesUpInLight ? 1.0 : 0.0, $maxRange);
    }

    public static function leapAtTarget(int $priority, float $height) : self{
        return new self(self::LEAP_AT_TARGET, $priority, $height);
    }

    public static function slimeAttack(int $priority) : self{
        return new self(self::SLIME_ATTACK, $priority);
    }

    public static function slimeRandomDirection(int $priority) : self{
        return new self(self::SLIME_RANDOM_DIRECTION, $priority);
    }

    public static function swell(int $priority) : self{
        return new self(self::SWELL, $priority);
    }

    public static function rangedBowAttack(int $priority, float $speed, int $interval, float $radius) : self{
        return new self(self::RANGED_BOW_ATTACK, $priority, $speed, (float) $interval, $radius);
    }

    public static function rangedAttack(int $priority, float $speed, int $minInterval, int $maxInterval, float $radius, float $minRange = 0.0) : self{
        return new self(self::RANGED_ATTACK, $priority, $speed, (float) $minInterval, (float) $maxInterval, $radius, $minRange);
    }

    public static function flyingTarget(int $priority, float $range) : self{
        return new self(self::FLYING_TARGET, $priority, $range, 1.0, 10.0);
    }

    public static function fireballAttack(int $priority, float $range, int $warnTick, int $shootTick, int $cooldown) : self{
        return new self(self::FIREBALL_ATTACK, $priority, $range, (float) $warnTick, (float) $shootTick, (float) $cooldown);
    }

    public function encode() : string{
        return pack("CCg6", $this->type, $this->priority, ...$this->params);
    }
}