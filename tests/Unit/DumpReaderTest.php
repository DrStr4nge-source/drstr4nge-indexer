<?php

namespace Tests\Unit;

use App\Models\Predb;
use App\Services\Pre\DumpReader;
use PHPUnit\Framework\TestCase;

class DumpReaderTest extends TestCase
{
    private function rows(string $text): array
    {
        $h = fopen('php://memory', 'r+');
        fwrite($h, $text);
        rewind($h);
        return iterator_to_array(DumpReader::read($h), false);
    }

    public function test_nzedb_format(): void
    {
        $l1 = "'Some.Show.S01E05.720p.BluRay.x264-GRP'\t\t\\N\t\t'2626MB'\t\t\\N\t\t''\t\t'0'\t\t\\N\t\t'X264'\t\t'2024-05-01 11:45:36'\t\t'xrel'\t\t'0'\t\t\\N\r\n";
        $l2 = "'Film.2023.German.DL.1080p.WEB.h264-ABC'\t\t\\N\t\t'5790MB'\t\t'61'\t\t''\t\t'2'\t\t'dupe.2023-01-01'\t\t'Movie HD-1080p'\t\t'2023-04-30 08:12:25'\t\t'xrelp2p'\t\t'0'\t\t\\N\r\n";
        $l3 = "'kurz'\t\t\\N\t\t\\N\t\t\\N\t\t''\t\t'0'\t\t\\N\t\t\\N\t\t'2024-01-01 00:00:00'\t\t'x'\t\t'0'\t\t\\N\r\n";
        $r = $this->rows($l1 . $l2 . $l3);
        $this->assertCount(2, $r); // zu kurzer Titel fällt weg
        $this->assertSame('Some.Show.S01E05.720p.BluRay.x264-GRP', $r[0]['title']);
        $this->assertSame(2626 * 1024 * 1024, $r[0]['size']);
        $this->assertSame('2024-05-01 11:45:36', $r[0]['predate']);
        $this->assertSame('xrel', $r[0]['source']);
        $this->assertSame(Predb::NONE, $r[0]['nuked']);
        $this->assertSame(61, $r[1]['files']);
        $this->assertSame(Predb::NUKED, $r[1]['nuked']);       // nZEDb 2 = nuked
        $this->assertSame('dupe.2023-01-01', $r[1]['nuke_reason']);
    }

    public function test_csv_mit_kopfzeile(): void
    {
        $r = $this->rows("release;section;size;files;pretime;nuke;reason\nA.Movie.2020.1080p-XYZ;X264;4500;50;1600000000;0;\nB.Show.S01E01-TV;TV;350MB;20;2021-02-03 04:05:06;1;bad.ar\n");
        $this->assertCount(2, $r);
        $this->assertSame(4500 * 1024 * 1024, $r[0]['size']);   // reine Zahl = MB
        $this->assertSame(gmdate('Y-m-d H:i:s', 1600000000), $r[0]['predate']);
        $this->assertSame(Predb::NUKED, $r[1]['nuked']);
        $this->assertSame('bad.ar', $r[1]['nuke_reason']);
        $this->assertSame('TV', $r[1]['category']);
    }

    public function test_csv_zeile_mit_zu_vielen_feldern_bricht_nicht_ab(): void
    {
        // Komma im Grund ohne Anführungszeichen: ein Feld mehr als im Kopf
        $r = $this->rows("title,predate,size,reason\nA.Movie.2020-XYZ,2021-01-01 00:00:00,700,dupe, older\nB.Show.S01E01-TV,2021-01-02 00:00:00,350,\n");
        $this->assertCount(2, $r);
        $this->assertSame('B.Show.S01E01-TV', $r[1]['title']);
    }

    public function test_sql_dump_skwirll(): void
    {
        $r = $this->rows(<<<'SQL'
-- MySQL dump 10.13
/*!40101 SET @saved_cs_client     = @@character_set_client */;
CREATE TABLE `temp_dump` (
  `name` varchar(255) NOT NULL,
  `category` varchar(255) NOT NULL DEFAULT 'PRE',
  `group` varchar(255) NOT NULL,
  `files` int(10) unsigned DEFAULT NULL,
  `size` int(10) unsigned DEFAULT NULL,
  `imdb_id` varchar(255) DEFAULT NULL,
  `nuke_status` int(11) DEFAULT NULL,
  `nuke_status_reason` varchar(255) DEFAULT NULL,
  `nuke_status_updated_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  UNIQUE KEY `releases_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
LOCK TABLES `temp_dump` WRITE;
INSERT INTO `temp_dump` VALUES
('___Dreagaenn_-_Opera-CDR-2009-CRUELTY','MUSIC','CRUELTY',1,24,NULL,NULL,NULL,NULL,'2010-05-26 16:16:14'),
('Some.Movie.2024.German.1080p.WEB.x264-GRP','X264','GRP',45,4300,'tt1234567',1,'dupe, it\'s older (P2P)','2024-01-02 00:00:00','2024-01-01 10:00:00'),
('Show.S01E01.720p.HDTV.x264-ABC','TV','ABC',NULL,NULL,NULL,NULL,NULL,NULL,'2023-11-11 21:19:46');
INSERT INTO `temp_dump` VALUES ('A.B.C.2020-XYZ1','APPS','XYZ',2,10,NULL,NULL,NULL,NULL,'2020-01-01 00:00:00'),('D.E.F.2021-XYZ2','APPS','XYZ',3,20,NULL,2,'unnuke ok','2021-01-01 00:00:00','2021-01-01 00:00:00');
UNLOCK TABLES;
SQL);
        $this->assertCount(5, $r);
        $this->assertSame('___Dreagaenn_-_Opera-CDR-2009-CRUELTY', $r[0]['title']);
        $this->assertSame(24 * 1024 * 1024, $r[0]['size']);
        $this->assertSame('2010-05-26 16:16:14', $r[0]['predate']);
        $this->assertSame("dupe, it's older (P2P)", $r[1]['nuke_reason']);
        $this->assertSame(\App\Models\Predb::NUKED, $r[1]['nuked']);
        $this->assertSame('D.E.F.2021-XYZ2', $r[4]['title']);
        $this->assertSame(\App\Models\Predb::UNNUKED, $r[4]['nuked']);
    }
}
