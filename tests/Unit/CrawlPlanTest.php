<?php
namespace Tests\Unit;

use App\Support\CrawlPlan;
use PHPUnit\Framework\TestCase;

class CrawlPlanTest extends TestCase
{
    public function test_wenige_verbindungen_viele_gruppen(): void
    {
        // Der Fall vom 09.12.2026: vier Verbindungen, fünf Gruppen. Früher: null Helfer.
        $this->assertSame(['heads' => 1, 'backlog' => 3], CrawlPlan::lanes(4, 5, 8));
        $this->assertSame(['heads' => 1, 'backlog' => 1], CrawlPlan::lanes(2, 9, 8));
    }

    public function test_viele_verbindungen(): void
    {
        $this->assertSame(['heads' => 5, 'backlog' => 13], CrawlPlan::lanes(20, 5, 8));   // Gruppen + Helfer begrenzen
        $this->assertSame(['heads' => 5, 'backlog' => 15], CrawlPlan::lanes(20, 12, 8));  // freie Verbindungen begrenzen
        $this->assertSame(['heads' => 3, 'backlog' => 11], CrawlPlan::lanes(50, 3, 8));   // nie mehr fürs Neueste als Gruppen
    }

    public function test_nie_mehr_prozesse_als_verbindungen(): void
    {
        foreach ([2, 3, 4, 7, 8, 20, 50] as $c) {
            foreach ([1, 2, 5, 30] as $g) {
                $p = CrawlPlan::lanes($c, $g, 8);
                $this->assertLessThanOrEqual($c, $p['heads'] + $p['backlog'], "$c Verbindungen, $g Gruppen");
                $this->assertGreaterThanOrEqual(1, $p['heads']);
                $this->assertGreaterThanOrEqual(1, $p['backlog']);
            }
        }
    }
}
