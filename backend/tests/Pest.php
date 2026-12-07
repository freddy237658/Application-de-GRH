<?php

use Tests\TestCase;

/*
| Pest exécute aussi les tests écrits en classes PHPUnit.
| Les nouveaux tests peuvent être écrits dans l'un ou l'autre style.
*/
pest()->extend(TestCase::class)->in('Feature');
