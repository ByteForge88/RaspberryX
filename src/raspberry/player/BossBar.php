<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\network\mcpe\protocol\BossEventPacket;

use InvalidArgumentException;

use function is_finite;
use function strlen;

class BossBar{

    public const int PINK = 0;
    public const int BLUE = 1;
    public const int RED = 2;
    public const int GREEN = 3;
    public const int YELLOW = 4;
    public const int PURPLE = 5;
    public const int REBECCA_PURPLE = 6;
    public const int WHITE = 7;

    public const int PROGRESS = 0;
    public const int NOTCHED_6 = 1;
    public const int NOTCHED_10 = 2;
    public const int NOTCHED_12 = 3;
    public const int NOTCHED_20 = 4;

    private bool $visible = false;
    private string $title = "";
    private string $filteredTitle = "";
    private float $progress = 1.0;
    private int $color = self::PURPLE;
    private int $overlay = self::PROGRESS;

    private readonly Player $player;

    /**
     * @internal
     */
    public function __construct(Player $player){
        $this->player = $player;
    }

    public function show(string $title, float $progress = 1.0, int $color = self::PURPLE, int $overlay = self::PROGRESS, string $filteredTitle = "") : void{
        self::checkTitle($title, $filteredTitle);
        self::checkProgress($progress);
        self::checkStyle($color, $overlay);

        $this->title = $title;
        $this->filteredTitle = $filteredTitle;
        $this->progress = $progress;
        $this->color = $color;
        $this->overlay = $overlay;

        if($this->visible){
            $this->send(BossEventPacket::TYPE_HIDE);
        }

        $this->visible = true;
        $this->send(BossEventPacket::TYPE_SHOW);
    }

    public function hide() : void{
        if($this->visible){
            $this->visible = false;
            $this->send(BossEventPacket::TYPE_HIDE);
        }
    }

    public function isVisible() : bool{
        return $this->visible;
    }

    public function setTitle(string $title, string $filteredTitle = "") : void{
        self::checkTitle($title, $filteredTitle);
        $this->title = $title;
        $this->filteredTitle = $filteredTitle;

        if($this->visible){
            $this->send(BossEventPacket::TYPE_TITLE);
        }
    }

    public function setProgress(float $progress) : void{
        self::checkProgress($progress);

        if($progress !== $this->progress){
            $this->progress = $progress;

            if($this->visible){
                $this->send(BossEventPacket::TYPE_PROGRESS);
            }
        }
    }

    public function setStyle(int $color, int $overlay = self::PROGRESS) : void{
        self::checkStyle($color, $overlay);
        $this->color = $color;
        $this->overlay = $overlay;

        if($this->visible){
            $this->send(BossEventPacket::TYPE_STYLE);
        }
    }

    /**
     * @internal
     */
    public function resend() : void{
        if($this->visible){
            $this->send(BossEventPacket::TYPE_SHOW);
        }
    }

    private function send(int $type) : void{
        $this->player->getNetworkSession()->sendDataPacket(BossEventPacket::create($this->player->getId(), $type, $this->title,
            $this->progress, $this->color, $this->overlay, $this->filteredTitle));
    }

    private static function checkTitle(string $title, string $filteredTitle) : void{
        if(strlen($title) > 256 || strlen($filteredTitle) > 256){
            throw new InvalidArgumentException("Boss bar titles cannot exceed 256 bytes");
        }
    }

    private static function checkProgress(float $progress) : void{
        if(!is_finite($progress) || $progress < 0.0 || $progress > 1.0){
            throw new InvalidArgumentException("Boss bar progress must be between 0 and 1");
        }
    }

    private static function checkStyle(int $color, int $overlay) : void{
        if($color < self::PINK || $color > self::WHITE || $overlay < self::PROGRESS || $overlay > self::NOTCHED_20){
            throw new InvalidArgumentException("Unknown boss bar color or overlay");
        }
    }
}