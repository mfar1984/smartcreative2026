<?php

namespace App\Games\Rally;

use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * The stages the rally game can be driven on, as the server knows them.
 *
 * Read from resources/games/rally: `stages.json` lists every stage with its
 * length and par time, and each stage's own file holds the road itself. Both are
 * written by tools/build-stages.mjs and committed; the server runs no JavaScript
 * and builds nothing, it only reads them.
 *
 * The server has to know the stages, rather than leave them to the browser, for
 * one reason: a result cannot be checked against a road the server has never
 * seen. The length here is what makes "nobody can finish this in under 45
 * seconds" a fact instead of a guess.
 */
class StageCatalogue
{
    private readonly string $path;

    /** @var array{top_speed_mps: float|int, stages: array<int, array<string, mixed>>}|null */
    private ?array $manifest = null;

    public function __construct(?string $path = null)
    {
        $this->path = rtrim($path ?? resource_path('games/rally'), '/\\');
    }

    /** The car's top speed in metres a second: the same figure the driving model uses. */
    public function topSpeed(): float
    {
        return (float) $this->manifest()['top_speed_mps'];
    }

    /**
     * Every stage, briefly.
     *
     * @return array<int, array{id: string, name: string, surface: string, length_m: int, par_ms: int}>
     */
    public function all(): array
    {
        return $this->manifest()['stages'];
    }

    /** @return array<int, string> */
    public function ids(): array
    {
        return array_column($this->all(), 'id');
    }

    /** @return array{id: string, name: string, surface: string, length_m: int, par_ms: int}|null */
    public function find(string $id): ?array
    {
        foreach ($this->all() as $stage) {
            if ($stage['id'] === $id) {
                return $stage;
            }
        }

        return null;
    }

    /**
     * One stage in full, road and all, as the browser is sent it.
     *
     * @return array<string, mixed>
     */
    public function stage(string $id): array
    {
        if ($this->find($id) === null) {
            throw new RuntimeException(sprintf('There is no rally stage "%s" in the catalogue.', $id));
        }

        return $this->read($this->path . DIRECTORY_SEPARATOR . 'stages' . DIRECTORY_SEPARATOR . $id . '.json');
    }

    /**
     * The order one challenge works through the stages in.
     *
     * Shuffled from the challenge's id, so two challenges running side by side
     * are not on the same stage at the same hour, and always the same shuffle
     * for the same challenge, so adding rounds later continues the order rather
     * than starting a new one.
     *
     * @return array<int, string>
     */
    public function rotation(int $challengeId): array
    {
        $ids = $this->ids();

        sort($ids);

        return (new Randomizer(new Mt19937($challengeId)))->shuffleArray($ids);
    }

    /**
     * The stage for one round.
     *
     * Never the stage of the round before, as long as the catalogue holds more
     * than one. Going round a shuffled list already guarantees that; the check
     * is for the round that follows a break in the sequence.
     */
    public function pick(int $challengeId, int $sequence, ?string $previous): string
    {
        $order = $this->rotation($challengeId);
        $count = count($order);

        if ($count === 0) {
            throw new RuntimeException('The rally stage catalogue is empty. Run "npm run build:stages" and commit the result.');
        }

        $index = ($sequence - 1) % $count;

        if ($count > 1 && $order[$index] === $previous) {
            $index = ($index + 1) % $count;
        }

        return $order[$index];
    }

    /** The quickest a stage can possibly be driven, in milliseconds: its whole length at top speed. */
    public function floorMs(string $id): int
    {
        return (int) ceil($this->find($id)['length_m'] / $this->topSpeed() * 1000);
    }

    private function manifest(): array
    {
        return $this->manifest ??= $this->read($this->path . DIRECTORY_SEPARATOR . 'stages.json');
    }

    private function read(string $file): array
    {
        if (! is_file($file)) {
            throw new RuntimeException(sprintf('The rally stage file %s is missing.', $file));
        }

        $data = json_decode((string) file_get_contents($file), true);

        if (! is_array($data)) {
            throw new RuntimeException(sprintf('The rally stage file %s is not valid JSON.', $file));
        }

        return $data;
    }
}
