<?php

declare(strict_types=1);

namespace raspberry\item;

use raspberry\item\enchantment\Enchantment;

use function mt_rand;

class Durability{

    private function __construct(){
    }

    /**
     * Applies one use. The original item is returned when Unbreaking saves the use.
     */
    public static function wear(Item $item, int $amount) : Item{
        $maxDamage = $item->getMaxDurability();

        if($amount <= 0 || $maxDamage === 0 || $item->isNull()){
            return $item;
        }

        $level = $item->getEnchantmentLevel(Enchantment::UNBREAKING);

        if($level > 0){
            $rolls = $level + 1;
            $armor = ArmorInfo::getDefense($item->getId()) > 0 || $item->getId() === ItemIds::WOLF_ARMOR;
            $wears = $armor ? mt_rand(1, 5 * $rolls) <= 3 * $rolls + 2 : mt_rand(1, $rolls) === 1;

            if(!$wears){
                return $item;
            }
        }

        return $amount > $maxDamage - $item->getDamage() ? Item::air() : (clone $item)->setDamage($item->getDamage() + $amount);
    }
}
