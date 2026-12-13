<?php

declare(strict_types=1);

namespace raspberry\form;

use raspberry\network\mcpe\protocol\ModalFormResponsePacket;

use JsonException;
use InvalidArgumentException;

use function array_is_list;
use function count;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;
use function json_encode;

final readonly class Form{

    public const int USER_CLOSED = ModalFormResponsePacket::USER_CLOSED;
    public const int USER_BUSY = ModalFormResponsePacket::USER_BUSY;
    public const int SERVER_CLOSED = 2;

    /**
     * @var array<string, mixed>
     */
    private array $data;

    /** @param array<string, mixed> $data */
    private function __construct(array $data){
        $this->data = $data;
    }

    /**
     * Buttons may be strings or Bedrock button objects with text and an optional image.
     *
     * @param list<string|array{text: string, image?: array{type: string, data: string}}> $buttons
     */
    public static function simple(string $title, string $content, array $buttons) : self{
        if($buttons === [] || !array_is_list($buttons)){
            throw new InvalidArgumentException("A simple form needs a list of buttons");
        }

        foreach($buttons as $index => $button){
            if(is_string($button)){
                $buttons[$index] = ["text" => $button];
            }elseif(!is_array($button) || !is_string($button["text"] ?? null)){
                throw new InvalidArgumentException("Each form button needs text");
            }
        }

        return new self(["type" => "form", "title" => $title, "content" => $content, "buttons" => $buttons]);
    }

    public static function modal(string $title, string $content, string $yes, string $no) : self{
        return new self(["type" => "modal", "title" => $title, "content" => $content, "button1" => $yes, "button2" => $no]);
    }

    /**
     * @param list<array<string, mixed>> $elements Bedrock custom form elements
     */
    public static function custom(string $title, array $elements) : self{
        if(!array_is_list($elements)){
            throw new InvalidArgumentException("Custom form elements must be a list");
        }

        return new self(["type" => "custom_form", "title" => $title, "content" => $elements]);
    }

    public function isCustom() : bool{
        return $this->data["type"] === "custom_form";
    }

    /**
     * @throws JsonException
     */
    public function toJson() : string{
        return json_encode($this->data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @internal
     */
    public function accepts(mixed $value) : bool{
        return match($this->data["type"]){
            "form" => is_int($value) && isset($this->data["buttons"][$value]),
            "modal" => is_bool($value),
            "custom_form" => $this->acceptsCustom($value)
        };
    }

    private function acceptsCustom(mixed $value) : bool{
        $elements = $this->data["content"];

        if(!is_array($value) || !array_is_list($value) || count($value) !== count($elements)){
            return false;
        }

        foreach($elements as $index => $element){
            $answer = $value[$index];
            $valid = match($element["type"] ?? null){
                "label", "header", "divider" => $answer === null,
                "input" => is_string($answer),
                "toggle" => is_bool($answer),
                "slider" => (is_int($answer) || is_float($answer)) && $answer >= ($element["min"] ?? 0) && $answer <= ($element["max"] ?? 0),
                "dropdown" => is_int($answer) && isset($element["options"][$answer]),
                "step_slider" => is_int($answer) && isset($element["steps"][$answer]),
                default => false
            };

            if(!$valid){
                return false;
            }
        }

        return true;
    }
}