<?php

use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Unit', 'Integration');

require_once __DIR__.'/Contracts/RepositoryContracts.php';
