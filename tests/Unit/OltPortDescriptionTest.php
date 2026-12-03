<?php

namespace Tests\Unit;

use App\Models\OltPortDescription;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OltPortDescriptionTest extends TestCase
{
    private bool $schemaCreated = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('PDO SQLite driver is not installed.');
        }

        Schema::create('olt_port_descriptions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('olt_id');
            $table->unsignedTinyInteger('frame');
            $table->unsignedTinyInteger('slot');
            $table->unsignedTinyInteger('port');
            $table->string('description')->nullable();
            $table->timestamps();
        });
        $this->schemaCreated = true;
    }

    protected function tearDown(): void
    {
        if ($this->schemaCreated) {
            Schema::dropIfExists('olt_port_descriptions');
        }

        parent::tearDown();
    }

    public function test_it_finds_descriptions_using_the_complete_port_position(): void
    {
        OltPortDescription::query()->insert([
            [
                'olt_id' => 1,
                'frame' => 0,
                'slot' => 1,
                'port' => 0,
                'description' => 'DUTA port zero',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'olt_id' => 2,
                'frame' => 0,
                'slot' => 1,
                'port' => 0,
                'description' => 'BATAVIA port zero',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'olt_id' => 1,
                'frame' => 1,
                'slot' => 1,
                'port' => 0,
                'description' => 'DUTA frame one',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $descriptions = OltPortDescription::forPositions([
            ['olt_id' => 1, 'frame' => 0, 'slot' => 1, 'port' => 0],
            ['olt_id' => 2, 'frame' => 0, 'slot' => 1, 'port' => 0],
            ['olt_id' => 1, 'frame' => 1, 'slot' => 1, 'port' => 0],
        ]);

        $this->assertSame(
            'DUTA port zero',
            $descriptions->get(OltPortDescription::positionKey(1, 0, 1, 0))
        );
        $this->assertSame(
            'BATAVIA port zero',
            $descriptions->get(OltPortDescription::positionKey(2, 0, 1, 0))
        );
        $this->assertSame(
            'DUTA frame one',
            $descriptions->get(OltPortDescription::positionKey(1, 1, 1, 0))
        );
    }
}
