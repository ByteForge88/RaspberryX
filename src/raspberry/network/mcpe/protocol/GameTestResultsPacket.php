<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

use function mb_strcut;

final readonly class GameTestResultsPacket implements Packet{

    public const int MAX_ERROR_BYTES = 1024;

    public string $name;
    public bool $succeeded;
    public string $error;

    public function __construct(string $name = "", ?string $error = null){
        $this->name = $name;
        $this->succeeded = $error === null;
        $this->error = $error === null ? "" : mb_strcut($error, 0, self::MAX_ERROR_BYTES, "UTF-8");
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::GAME_TEST_RESULTS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeBool($this->succeeded);
        $writer->writeString($this->error, self::MAX_ERROR_BYTES);
        $writer->writeString($this->name, GameTestRequestPacket::MAX_NAME_BYTES);
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("GameTestResultsPacket is server-to-client only");
    }
}