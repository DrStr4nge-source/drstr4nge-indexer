<?php
namespace Tests\Unit;

use App\Services\Classifier;
use PHPUnit\Framework\TestCase;

class ClassifierTest extends TestCase
{
    public function test_ok(): void
    {
        $this->assertSame('ok', Classifier::status('Show.S01E01', ['a.rar', 'a.par2'], 5_000_000, false, 1_048_576));
    }

    public function test_blacklist_and_words(): void
    {
        $this->assertSame('spam', Classifier::status('Show.S01E01', ['a.rar'], 5_000_000, true));
        $this->assertSame('spam', Classifier::status('Cheap VIAGRA here', ['a.rar'], 5_000_000, false, 0, ['viagra']));
    }

    public function test_executables_only_is_spam(): void
    {
        $this->assertSame('spam', Classifier::status('Movie.2020.1080p', ['movie.exe', 'x.nfo'], 5_000_000));
        $this->assertSame('ok', Classifier::status('Game', ['setup.exe', 'data.rar'], 5_000_000));
    }

    public function test_too_small_is_spam(): void
    {
        $this->assertSame('spam', Classifier::status('Tiny', ['a.rar'], 1000, false, 1_048_576));
    }

    public function test_password_names(): void
    {
        $this->assertSame('passworded', Classifier::status('Show.S01E01 password protected', ['a.rar'], 5_000_000));
        $this->assertSame('passworded', Classifier::status('Show.S01E01 {{secret}}', ['a.rar'], 5_000_000));
        $this->assertSame('ok', Classifier::status('Bypass.Surgery.Documentary', ['a.mkv'], 5_000_000));
    }

    public function test_mindestgroesse_je_kategorie(): void
    {
        $by = [2000 => 120, 5000 => 120];
        $mb = 1_048_576;
        $this->assertSame(120 * $mb, Classifier::minSizeFor(2040, $mb, $by), 'Filme HD');
        $this->assertSame(120 * $mb, Classifier::minSizeFor(2100, $mb, $by), 'Filme Anime');
        $this->assertSame(120 * $mb, Classifier::minSizeFor(5080, $mb, $by), 'TV Doku');
        $this->assertSame($mb, Classifier::minSizeFor(3010, $mb, $by), 'Audio: nur die allgemeine Grenze');
        $this->assertSame($mb, Classifier::minSizeFor(0, $mb, $by), 'ohne Kategorie');
        $this->assertSame($mb, Classifier::minSizeFor(2040, $mb, [2000 => 0]), '0 = aus');
        $this->assertSame('spam', Classifier::status('Movie.2024.1080p', ['a.mkv'], 5 * $mb, false, Classifier::minSizeFor(2040, $mb, $by)));
        $this->assertSame('ok', Classifier::status('Movie.2024.1080p', ['a.mkv'], 700 * $mb, false, Classifier::minSizeFor(2040, $mb, $by)));
        $this->assertSame('ok', Classifier::status('Artist-Album-2024', ['a.mp3'], 5 * $mb, false, Classifier::minSizeFor(3010, $mb, $by)));
    }

    public function test_admin_werte_je_kategorie(): void
    {
        $mb = 1_048_576; $by = [2000 => 120, 5000 => 120];
        $this->assertSame(4000 * $mb, Classifier::minSizeFor(2045, $mb, $by, [2045 => 4000]), 'UHD eigener Wert');
        $this->assertSame(120 * $mb, Classifier::minSizeFor(2040, $mb, $by, [2045 => 4000]), 'HD bleibt beim Standard');
        $this->assertSame(300 * $mb, Classifier::minSizeFor(2040, $mb, $by, [2000 => 300]), 'Unterkategorie erbt Admin-Wert der Hauptkategorie');
        $this->assertSame(50 * $mb, Classifier::minSizeFor(2030, $mb, $by, [2000 => 300, 2030 => 50]), 'eigener Wert schlägt Hauptkategorie');
        $this->assertSame($mb, Classifier::minSizeFor(5060, $mb, $by, [5060 => 0]), '0 = keine eigene Grenze');
        $this->assertSame(20 * $mb, Classifier::minSizeFor(3010, $mb, $by, [3000 => 20]), 'Audio jetzt mit Grenze');
    }
}
