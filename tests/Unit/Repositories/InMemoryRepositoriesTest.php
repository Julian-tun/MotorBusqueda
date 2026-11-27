<?php

use App\Repositories\InMemory\InMemoryArticleTextRepository;
use App\Repositories\InMemory\InMemorySummaryRepository;

describe('InMemorySummaryRepository', function () {
    $repo = null;
    beforeEach(function () use (&$repo) {
        $repo = new InMemorySummaryRepository;
    });

    summaryRepositoryContract(function () use (&$repo) {
        return $repo;
    });
});

describe('InMemoryArticleTextRepository', function () {
    $repo = null;
    beforeEach(function () use (&$repo) {
        $repo = new InMemoryArticleTextRepository;
    });

    articleTextRepositoryContract(function () use (&$repo) {
        return $repo;
    });
});
