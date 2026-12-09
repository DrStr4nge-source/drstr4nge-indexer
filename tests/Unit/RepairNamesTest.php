<?php
namespace Tests\Unit;

use App\Console\Commands\RepairNames;
use PHPUnit\Framework\TestCase;

/**
 * Die Reparatur der am Bindestrich zerlegten Namen (Schaden bis 1.35.2) muss streng sein:
 * lieber einen kaputten Namen stehen lassen als einen guten zerstören.
 */
class RepairNamesTest extends TestCase
{
    public function test_zerlegte_szenenamen_werden_zusammengesetzt(): void
    {
        $this->assertSame('Show.S01E01.720p.WEB-DL.x264-TEAM',
            RepairNames::repariert('Show.S01E01.720p.WEB - DL.x264 - TEAM'));
        $this->assertSame('Titel.2004.German.AAC.576p.WEB-DL.AVC-Gruppe',
            RepairNames::repariert('Titel.2004.German.AAC.576p.WEB - DL.AVC - Gruppe'));
        $this->assertSame('Doku.ueber.Blu-Ray.Technik.2021.GERMAN.1080p-TVS',
            RepairNames::repariert('Doku.ueber.Blu - Ray.Technik.2021.GERMAN.1080p - TVS'));
    }

    public function test_namen_ohne_schaden_bleiben_unberuehrt(): void
    {
        $this->assertNull(RepairNames::repariert('Show.S01E01.720p.WEB-DL.x264-TEAM'));
        $this->assertNull(RepairNames::repariert('Some.Movie.2026.German.1080p.WEB.h264-GRP'));
    }

    public function test_echte_leerzeichen_im_namen_werden_nicht_angefasst(): void
    {
        // Nach dem Ersetzen bleiben Leerzeichen übrig: das war nie ein Szenename
        $this->assertNull(RepairNames::repariert('Die Sendung - Folge 3 - 1080p'));
        $this->assertNull(RepairNames::repariert('Artist - Album'));          // kein Punkt
        $this->assertNull(RepairNames::repariert('a - b'));                   // zu kurz
    }

    public function test_mehrere_trenner_hintereinander(): void
    {
        $this->assertSame('Film.2020.German.DL.1080p-GRP-REPACK',
            RepairNames::repariert('Film.2020.German.DL.1080p - GRP - REPACK'));
    }
}
