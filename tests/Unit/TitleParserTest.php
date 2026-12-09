<?php
namespace Tests\Unit;

use App\Services\TitleParser;
use PHPUnit\Framework\TestCase;

class TitleParserTest extends TestCase
{
    public function test_tv(): void
    {
        $this->assertSame(['type' => 'tv', 'title' => 'Show Name', 'year' => null, 'season' => 1, 'episode' => 2],
            TitleParser::parse('Show.Name.S01E02.1080p.WEB.h264-GRP'));
        $this->assertSame(['type' => 'tv', 'title' => 'Show Name', 'year' => 2019, 'season' => 2, 'episode' => 10],
            TitleParser::parse('Show.Name.2019.S02E10.720p'));
        $this->assertSame(['type' => 'tv', 'title' => 'Some Show', 'year' => null, 'season' => 3, 'episode' => null],
            TitleParser::parse('Some.Show.S03.1080p.WEB-DL'));
        $this->assertSame(['type' => 'tv', 'title' => 'Other Show', 'year' => null, 'season' => 4, 'episode' => 12],
            TitleParser::parse('Other_Show_4x12_720p'));
    }

    public function test_daily_and_anime(): void
    {
        $r = TitleParser::parse('The.Daily.Show.2024.05.12.720p');
        $this->assertSame('tv', $r['type']);
        $this->assertSame('The Daily Show', $r['title']);
        $r = TitleParser::parse('[SubsPlease] Some Anime - 05 (1080p)');
        $this->assertSame(['type' => 'tv', 'title' => 'Some Anime', 'year' => null, 'season' => null, 'episode' => 5], $r);
    }

    public function test_movies(): void
    {
        $this->assertSame(['type' => 'movie', 'title' => 'Movie Name', 'year' => 2021, 'season' => null, 'episode' => null],
            TitleParser::parse('Movie.Name.2021.1080p.BluRay.x264-GRP'));
        $this->assertSame(2019, TitleParser::parse('1917.2019.1080p.BluRay')['year']);
        $this->assertSame('1917', TitleParser::parse('1917.2019.1080p.BluRay')['title']);
        $this->assertSame('2001 A Space Odyssey', TitleParser::parse('2001.A.Space.Odyssey.1968.1080p.BluRay')['title']);
        $r = TitleParser::parse('Movie.Name.German.DL.2020.1080p.BluRay');
        $this->assertSame('Movie Name', $r['title']);
        $this->assertSame(2020, $r['year']);
    }

    public function test_unparseable(): void
    {
        $this->assertNull(TitleParser::parse('randomname'));
        $this->assertNull(TitleParser::parse('Movie.Without.Year.1080p'));
        $this->assertNull(TitleParser::parse('S01E01.720p'));
    }

    public function test_similarity(): void
    {
        $this->assertTrue(TitleParser::similarity('The Matrix', 'the.matrix') > 95);
        $this->assertTrue(TitleParser::similarity('Amélie', 'Amelie') > 90);
        $this->assertTrue(TitleParser::similarity('The Matrix', 'Completely Different') < 50);
        $this->assertSame(0.0, TitleParser::similarity('', 'x'));
    }

    public function test_fansub_namen_mit_beschreibung(): void
    {
        $r = TitleParser::parse('[Edotopia - noushi]_Nogizaka_Haruka_no_Himitsu_12_DVD_[F15A1FA5].mkv Nogizaka Haruka S1 Ep.01 - 12 - MKV - Anime German sub by yoda85');
        $this->assertSame('Nogizaka Haruka no Himitsu', $r['title']);
        $this->assertSame(12, $r['episode']);
        $this->assertSame(1, $r['season']);
        $this->assertSame('tv', $r['type']);

        $r = TitleParser::parse('[FH - Subs] 11eyes EP2 720p ger.sub.mp4 11 Eyes Ep.02 - MP4 - Anime German sub by yoda85');
        $this->assertSame('11eyes', $r['title']);
        $this->assertSame(2, $r['episode']);

        $r = TitleParser::parse('[SubsPlease] Jujutsu Kaisen - 24 (1080p) [A1B2C3D4].mkv');
        $this->assertSame('Jujutsu Kaisen', $r['title']);
        $this->assertSame(24, $r['episode']);
    }

    public function test_normale_namen_bleiben_wie_sie_sind(): void
    {
        $this->assertSame('Nordwind', TitleParser::parse('Nordwind.2026.German.DL.1080p.BluRay.x264-GRP')['title']);
        $this->assertSame(2026, TitleParser::parse('Nordwind.2026.German.DL.1080p.BluRay.x264-GRP')['year']);
        $r = TitleParser::parse('Dark.S02E11.German.DL.1080p.WEB.x264-TV');
        $this->assertSame('Dark', $r['title']);
        $this->assertSame(2, $r['season']);
        $this->assertSame(11, $r['episode']);
        $this->assertNull(TitleParser::parse('Irgendwas.ohne.alles-GRP'), 'ohne Merkmale kein Titel');
    }
}
