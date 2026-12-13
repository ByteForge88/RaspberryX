<?php

declare(strict_types=1);

namespace raspberry\form;

use raspberry\event\player\PlayerDataDrivenScreenClosedEvent;

use raspberry\network\mcpe\protocol\ClientboundCloseFormPacket;
use raspberry\network\mcpe\protocol\ClientboundDataDrivenUICloseScreenPacket;
use raspberry\network\mcpe\protocol\ClientboundDataDrivenUIReloadPacket;
use raspberry\network\mcpe\protocol\ClientboundDataDrivenUIShowScreenPacket;
use raspberry\network\mcpe\protocol\ModalFormRequestPacket;
use raspberry\network\mcpe\protocol\ModalFormResponsePacket;
use raspberry\network\mcpe\protocol\ServerboundDataDrivenScreenClosedPacket;
use raspberry\network\mcpe\protocol\ServerSettingsResponsePacket;
use raspberry\network\mcpe\protocol\types\DataDrivenScreenClosedReason;

use raspberry\player\Player;

use Closure;
use InvalidArgumentException;
use JsonException;
use LogicException;
use Throwable;

use function json_decode;
use function strlen;

class FormSession{

    /** @var array<int, array{Form, Closure}> */
    private array $pending = [];

    /**
     * @var array<int, string>
     */
    private array $dataDrivenScreens = [];

    private int $nextFormId = 0;

    /** @var array{Form, string, Closure|null}|null */
    private ?array $settings = null;

    private ?int $settingsId = null;

    private bool $settingsRequested = false;

    private readonly Player $player;

    /**
     * @internal
     */
    public function __construct(Player $player){
        $this->player = $player;
    }

    /**
     * @param Closure(Player, array|bool|int|null, ?int) : void $onResponse
     */
    public function send(Form $form, Closure $onResponse) : int{
        if(!$this->player->isSpawned() || !$this->player->isOnline()){
            throw new LogicException("A player must be in game to show a form");
        }

        $json = $form->toJson();
        $id = $this->allocateId();
        $this->pending[$id] = [$form, $onResponse];
        $this->player->getNetworkSession()->sendDataPacket(ModalFormRequestPacket::create($id, $json));
        return $id;
    }

    public function showDataDrivenScreen(string $screenId, ?int $dataInstanceId) : ?int{
        if(!$this->player->isSpawned() || !$this->player->isOnline()){
            return null;
        }

        if($screenId === "" || strlen($screenId) > ClientboundDataDrivenUIShowScreenPacket::MAX_SCREEN_ID_LENGTH){
            throw new InvalidArgumentException("Invalid data-driven screen ID");
        }

        if($dataInstanceId !== null && ($dataInstanceId < 0 || $dataInstanceId > 0xffffffff)){
            throw new InvalidArgumentException("Data-driven screen data instance ID must be an unsigned 32-bit integer");
        }

        $formId = $this->allocateId();
        $this->dataDrivenScreens[$formId] = $screenId;
        $this->player->getNetworkSession()->sendDataPacket(new ClientboundDataDrivenUIShowScreenPacket($screenId, $formId, $dataInstanceId));
        return $formId;
    }

    public function closeDataDrivenScreen(?int $formId) : bool{
        if(!$this->player->isSpawned() || !$this->player->isOnline()){
            return false;
        }

        if($formId === null){
            $closed = $this->dataDrivenScreens;
            $this->dataDrivenScreens = [];
            $reason = DataDrivenScreenClosedReason::PROGRAMMATIC_CLOSE_ALL;
        }elseif(isset($this->dataDrivenScreens[$formId])){
            $closed = [$formId => $this->dataDrivenScreens[$formId]];
            unset($this->dataDrivenScreens[$formId]);
            $reason = DataDrivenScreenClosedReason::PROGRAMMATIC_CLOSE;
        }else{
            return false;
        }

        $this->player->getNetworkSession()->sendDataPacket(new ClientboundDataDrivenUICloseScreenPacket($formId));

        foreach($closed as $id => $screenId){
            new PlayerDataDrivenScreenClosedEvent($this->player, $id, $screenId, $reason)->call();
        }

        return true;
    }

    public function reloadDataDrivenUI() : bool{
        if(!$this->player->isSpawned() || !$this->player->isOnline()){
            return false;
        }

        $this->player->getNetworkSession()->sendDataPacket(new ClientboundDataDrivenUIReloadPacket());
        return true;
    }

    /**
     * @internal
     */
    public function handleDataDrivenScreenClosed(ServerboundDataDrivenScreenClosedPacket $packet) : void{
        $screenId = $this->dataDrivenScreens[$packet->formId] ?? null;
        $reason = DataDrivenScreenClosedReason::tryFrom($packet->closeReason);

        if($screenId === null || $reason === null){
            return;
        }

        unset($this->dataDrivenScreens[$packet->formId]);
        new PlayerDataDrivenScreenClosedEvent($this->player, $packet->formId, $screenId, $reason)->call();
    }

    /**
     * Closes every server form currently on the client and cancels pending modal callbacks.
     */
    public function closeAll() : void{
        $pending = $this->pending;
        $this->pending = [];

        if($this->player->isSpawned() && $this->player->isOnline()){
            $this->player->getNetworkSession()->sendDataPacket(new ClientboundCloseFormPacket());
        }

        foreach($pending as [, $onResponse]){
            $this->invokeCallback($onResponse, null, Form::SERVER_CLOSED);
        }
    }

    /**
     * @param (Closure(Player, array|bool|int|null, ?int) : void)|null $onResponse
     */
    public function setServerSettings(?Form $form, ?Closure $onResponse) : void{
        if($form !== null && !$form->isCustom()){
            throw new InvalidArgumentException("The server settings tab requires a custom form");
        }

        $this->settings = $form === null ? null : [$form, $form->toJson(), $onResponse];
        $this->settingsId = null;

        if($this->settingsRequested && $this->player->isOnline()){
            $this->sendServerSettings();
        }
    }

    /**
     * @internal
     */
    public function sendServerSettings() : void{
        $this->settingsRequested = true;

        if($this->settings === null){
            return;
        }

        [, $json] = $this->settings;
        $this->settingsId = $this->allocateId();
        $this->player->getNetworkSession()->sendDataPacket(ServerSettingsResponsePacket::create($this->settingsId, $json));
    }

    /**
     * @internal
     */
    public function handleResponse(ModalFormResponsePacket $packet) : void{
        if($packet->formId === $this->settingsId && $this->settings !== null){
            //The client can submit the same settings tab again while it remains configured.
            [$form, , $onResponse] = $this->settings;
        }else{
            $pending = $this->pending[$packet->formId] ?? null;

            if($pending === null){
                return;
            }

            unset($this->pending[$packet->formId]);
            [$form, $onResponse] = $pending;
        }

        if($onResponse === null){
            return;
        }

        $reason = $packet->cancelReason;
        $response = null;

        if($reason === null){
            if($packet->responseData === null){
                return;
            }

            try{
                $response = json_decode($packet->responseData, false, 64, JSON_THROW_ON_ERROR);
            }catch(JsonException){
                return;
            }

            if($response === null){
                $reason = Form::USER_CLOSED;
            }elseif(!$form->accepts($response)){
                return;
            }
        }elseif($reason !== Form::USER_CLOSED && $reason !== Form::USER_BUSY){
            return;
        }

        $this->invokeCallback($onResponse, $response, $reason);
    }

    /**
     * @internal
     */
    public function clear() : void{
        $this->pending = [];
        $this->dataDrivenScreens = [];
        $this->settings = null;
        $this->settingsId = null;
        $this->settingsRequested = false;
    }

    /**
     * @param Closure(Player, array|bool|int|null, ?int) : void $onResponse
     */
    private function invokeCallback(Closure $onResponse, array|bool|int|null $response, ?int $reason) : void{
        try{
            $onResponse($this->player, $response, $reason);
        }catch(Throwable $error){
            $this->player->getNetworkSession()->getServer()->getLogger()->error("Form callback for {$this->player->getName()} failed: " . $error->getMessage());
        }
    }

    private function allocateId() : int{
        do{
            $this->nextFormId = ($this->nextFormId + 1) & 0xffffffff;
        }while($this->nextFormId === $this->settingsId || isset($this->pending[$this->nextFormId]) || isset($this->dataDrivenScreens[$this->nextFormId]));

        return $this->nextFormId;
    }
}