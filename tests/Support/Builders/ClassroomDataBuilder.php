<?php

declare(strict_types=1);

namespace Tag\Tests\Support\Builders;

use Faker\Generator;

use function array_merge;

/**
 * Builder de dados sinteticos de turma para testes sem bootstrap do Yii.
 * Nota: os metodos generateRandom* do CustomProvider legado usam array_rand/random_int
 * e nao seguem o seed do Faker; use withName() para nomes totalmente deterministicos.
 */
final class ClassroomDataBuilder
{
    private const int DEFAULT_SCHOOL_YEAR = 2026;

    private readonly Generator $faker;

    /** @var array<string, mixed> */
    private array $overrides = [];

    private function __construct(?int $seed = null)
    {
        $this->faker = FakerFactory::create($seed);
    }

    public static function aClassroom(?int $seed = null): self
    {
        return new self($seed);
    }

    public function withName(string $name): self
    {
        $this->overrides['name'] = $name;

        return $this;
    }

    public function withSchoolYear(int $year): self
    {
        $this->overrides['school_year'] = $year;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        /** @var string $name */
        $name = $this->faker->generateRandomClassName();
        /** @var string $initialTime */
        $initialTime = $this->faker->generateRandomTime();
        if ($initialTime === '23:59') {
            $initialTime = '07:30';
        }
        /** @var string $finalTime */
        $finalTime = $this->faker->generateRandomEndTime($initialTime);

        $defaults = [
            'name' => $name,
            'school_year' => self::DEFAULT_SCHOOL_YEAR,
            'initial_time' => $initialTime,
            'final_time' => $finalTime,
        ];

        return array_merge($defaults, $this->overrides);
    }
}
