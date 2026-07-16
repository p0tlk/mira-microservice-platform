<?php

declare(strict_types=1);

use Artprima\PrometheusMetricsBundle\ArtprimaPrometheusMetricsBundle;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Nelmio\ApiDocBundle\NelmioApiDocBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\MakerBundle\MakerBundle;
use Symfony\Bundle\MonologBundle\MonologBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

return [
    FrameworkBundle::class                 => ['all' => true],
    MakerBundle::class                     => ['dev' => true],
    MonologBundle::class                   => ['all' => true],
    SecurityBundle::class                  => ['all' => true],
    DoctrineBundle::class                  => ['all' => true],
    DoctrineMigrationsBundle::class        => ['all' => true],
    ArtprimaPrometheusMetricsBundle::class => ['all' => true],
    NelmioApiDocBundle::class              => ['all' => true],
    TwigBundle::class                      => ['all' => true],
    TwigExtraBundle::class                 => ['all' => true],
];
