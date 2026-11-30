<?php

declare(strict_types=1);

namespace Tag\Tests\Support\Builders;

use Faker\Generator;

use function array_merge;

/**
 * Builder de dados sinteticos de aluno para testes sem bootstrap do Yii.
 */
final class StudentDataBuilder
{
    private readonly Generator $faker;

    /** @var array<string, mixed> */
    private array $overrides = [];

    private function __construct(?int $seed = null)
    {
        $this->faker = FakerFactory::create($seed);
    }

    public static function aStudent(?int $seed = null): self
    {
        return new self($seed);
    }

    public function withName(string $name): self
    {
        $this->overrides['name'] = $name;

        return $this;
    }

    public function withCns(string $cns): self
    {
        $this->overrides['cns'] = $cns;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        /** @var string $cns */
        $cns = $this->faker->cnsNumber();
        /** @var string $nis */
        $nis = $this->faker->nisNumber();
        /** @var string $inepId */
        $inepId = $this->faker->inepId();
        /** @var string $civilRegister */
        $civilRegister = $this->faker->matriculaRegistroCivil();
        /** @var string $filiation1 */
        $filiation1 = $this->faker->filiationName();
        /** @var string $filiation2 */
        $filiation2 = $this->faker->filiationName();

        $defaults = [
            'name' => $this->faker->name(),
            'cns' => $cns,
            'nis' => $nis,
            'inep_id' => $inepId,
            'civil_register_number' => $civilRegister,
            'filiation_1' => $filiation1,
            'filiation_2' => $filiation2,
            'birthday' => $this->faker->dateTimeBetween('2012-01-01', '2020-12-31')->format('Y-m-d'),
        ];

        return array_merge($defaults, $this->overrides);
    }
}
