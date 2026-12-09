<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

class BookEditPacket implements Packet{

    public const int REPLACE_PAGE = 0;
    public const int ADD_PAGE = 1;
    public const int DELETE_PAGE = 2;
    public const int SWAP_PAGES = 3;
    public const int SIGN_BOOK = 4;

    public int $slot = 0;
    public int $action = self::REPLACE_PAGE;
    public int $page = 0;
    public int $secondaryPage = 0;
    public string $text = "";
    public string $photo = "";
    public string $title = "";
    public string $author = "";
    public string $xuid = "";

    public static function getPacketId() : int{
        return ProtocolPacketIds::BOOK_EDIT_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarInt($this->slot);
        $writer->writeUnsignedVarInt($this->action);

        switch($this->action){
            case self::REPLACE_PAGE:
            case self::ADD_PAGE:
                $writer->writeVarInt($this->page);
                $writer->writeString($this->text);
                $writer->writeString($this->photo);
                break;
            case self::DELETE_PAGE:
                $writer->writeVarInt($this->page);
                break;
            case self::SWAP_PAGES:
                $writer->writeVarInt($this->page);
                $writer->writeVarInt($this->secondaryPage);
                break;
            case self::SIGN_BOOK:
                $writer->writeString($this->title);
                $writer->writeString($this->author);
                $writer->writeString($this->xuid);
                break;
            default:
                throw new UnexpectedValueException("Unknown book edit action {$this->action}");
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->slot = $reader->readVarInt();
        $this->action = $reader->readUnsignedVarInt();

        switch($this->action){
            case self::REPLACE_PAGE:
            case self::ADD_PAGE:
                $this->page = $reader->readVarInt();
                $this->text = $reader->readString(768);
                $this->photo = $reader->readString(768);
                break;
            case self::DELETE_PAGE:
                $this->page = $reader->readVarInt();
                break;
            case self::SWAP_PAGES:
                $this->page = $reader->readVarInt();
                $this->secondaryPage = $reader->readVarInt();
                break;
            case self::SIGN_BOOK:
                $this->title = $reader->readString(768);
                $this->author = $reader->readString(768);
                $this->xuid = $reader->readString(768);
                break;
            default:
                throw new UnexpectedValueException("Unknown book edit action {$this->action}");
        }
    }
}
