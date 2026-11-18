<?php
declare(strict_types=1);

namespace TestApp\Support;

use Crustum\InertiaCakephp\Prop\ArrayableInterface;

/**
 * Broadcast order resource stub.
 */
class BroadcastOrderResource implements ArrayableInterface
{
    /**
     * The data that will be used.
     *
     * @var array<string, mixed>
     */
    private array $order;

    /**
     * Create a new resource instance.
     *
     * @param array<string, mixed> $resource Resource data
     */
    public function __construct(array $resource)
    {
        $this->order = $resource;
    }

    /**
     * Create a new resource instance.
     *
     * @param array<string, mixed> $resource Resource data
     * @return static
     */
    public static function make(array $resource): static
    {
        return new static($resource);
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->order['id'],
            'total' => $this->order['total'],
        ];
    }
}
