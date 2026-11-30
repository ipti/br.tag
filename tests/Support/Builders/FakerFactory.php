<?php

declare(strict_types=1);

namespace Tag\Tests\Support\Builders;

use CustomProvider;
use Faker\Factory;
use Faker\Generator;

/**
 * Fabrica Faker pt_BR enriquecida com o CustomProvider do TAG, sem dependencia do Yii.
 */
final class FakerFactory
{
    public static function create(?int $seed = null): Generator
    {
        $faker = Factory::create('pt_BR');
        $faker->addProvider(new CustomProvider($faker));

        if ($seed !== null) {
            $faker->seed($seed);
        }

        return $faker;
    }
}
