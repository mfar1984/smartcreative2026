<?php

namespace App\Games\Race;

use RuntimeException;

/**
 * The circuit the racing game is driven on, as the server knows it.
 *
 * Read from resources/games/race/circuit.json, which is written by
 * resources/js/games/race/tools/build-circuit.mjs and committed; the server
 * runs no JavaScript and builds nothing, it only reads the file. The browser
 * has the same file in its bundle, so the road a race is driven on and the
 * road its recording is checked against are one road.
 *
 * There is one circuit. The shape of this class (an id, and a circuit by id)
 * is what a second one would need.
 */
class CircuitCatalogue
{
    private readonly string $path;

    /** @var array<string, mixed>|null */
    private ?array $circuit = null;

    public function __construct(?string $path = null)
    {
        $this->path = rtrim($path ?? resource_path('games/race'), '/\\');
    }

    /** The circuit every round is raced on. */
    public function defaultId(): string
    {
        return (string) $this->read()['id'];
    }

    public function has(string $id): bool
    {
        return $id !== '' && $id === $this->defaultId();
    }

    /**
     * A circuit in full: its middle line, its width, where the barriers are.
     *
     * @return array<string, mixed>
     */
    public function circuit(string $id): array
    {
        if (! $this->has($id)) {
            throw new RuntimeException(sprintf('There is no racing circuit "%s" in the catalogue.', $id));
        }

        return $this->read();
    }

    public function name(string $id): string
    {
        return (string) $this->circuit($id)['name'];
    }

    /**
     * The quickest the given number of laps can be driven, in milliseconds:
     * all of it at the fastest any car is ever allowed to move, nitro and all.
     */
    public function floorMs(string $id, int $laps): int
    {
        $circuit = $this->circuit($id);

        return (int) ceil($laps * (float) $circuit['length_m'] / (float) $circuit['fastest_mps'] * 1000);
    }

    /** @return array<string, mixed> */
    private function read(): array
    {
        if ($this->circuit !== null) {
            return $this->circuit;
        }

        $file = $this->path . DIRECTORY_SEPARATOR . 'circuit.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        if (! is_array($data) || ! isset($data['id'], $data['centreline'], $data['length_m'], $data['step_m'], $data['wall_m'], $data['fastest_mps'])) {
            throw new RuntimeException('The racing circuit file is missing or cannot be read: ' . $file);
        }

        return $this->circuit = $data;
    }
}
