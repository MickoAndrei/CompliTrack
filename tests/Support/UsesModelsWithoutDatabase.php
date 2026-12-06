<?php

namespace Tests\Support;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Model;

/** Keep DTO-style model tests independent of earlier Laravel application tests. */
trait UsesModelsWithoutDatabase
{
    private ?ConnectionResolverInterface $previousModelResolver = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousModelResolver = Model::getConnectionResolver();
        Model::unsetConnectionResolver();
    }

    protected function tearDown(): void
    {
        if ($this->previousModelResolver) {
            Model::setConnectionResolver($this->previousModelResolver);
        } else {
            Model::unsetConnectionResolver();
        }
        parent::tearDown();
    }
}
