<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\locator\LocatorWaypoint;

use UnexpectedValueException;

use function count;

class LocatorBarPacket implements Packet{

    private const int MAX_WAYPOINTS = 40000;

    /**
     * @var list<LocatorWaypoint>
     */
    public array $waypoints;

    /**
     * @param list<LocatorWaypoint> $waypoints
     */
    public function __construct(array $waypoints = []){
        $this->waypoints = $waypoints;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::LOCATOR_BAR_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt(count($this->waypoints));

        foreach($this->waypoints as $waypoint){
            $waypoint->write($writer);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $count = $reader->readUnsignedVarInt();

        if($count > self::MAX_WAYPOINTS){
            throw new UnexpectedValueException("Too many locator waypoints");
        }

        $this->waypoints = [];

        for($i = 0; $i < $count; ++$i){
            $this->waypoints[] = LocatorWaypoint::read($reader);
        }
    }
}