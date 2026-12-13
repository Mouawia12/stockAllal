<?php

namespace Tests\Unit;

use App\Support\Highlight;
use App\Support\PhoneNumbers;
use PHPUnit\Framework\TestCase;

/** Le champ "telephone" de Gescomm est un texte libre : les formes vues sur stockallal (13/12/2026), chiffres inventes. */
class PhoneNumbersTest extends TestCase
{
    /** @return list<string> "numero [texte]" */
    private function read(?string ...$fields): array
    {
        return array_map(fn (array $n) => trim(($n['number'] ?? '').($n['label'] !== null ? " [{$n['label']}]" : '')), PhoneNumbers::parse(...$fields));
    }

    public function test_each_number_is_read_apart_and_written_the_same_way(): void
    {
        $this->assertSame(['033 85 12 34', '0555 12 34 56', '0661 22 33 44', '021 45 67 89 [KAR]', '0770 11 22 33 [FOURNIL]'],
            $this->read('033.85.12.34./0555 12 34 56/0661 22 33 44 / 021 45 67 89KAR/0770.112.233FOURNIL'));
        // colles par de simples espaces, sans barre
        $this->assertSame(['033 85 12 34', '0555 12 34 56', '0661 22 33 44'], $this->read('033-85-12-34  0555123456 0661.22.33.44'));
        $this->assertSame(['0555 12 34 56'], $this->read('0 555 12 34 56'));
        $this->assertSame(['0555 12 34 56'], $this->read('+213 (0) 555 12 34 56'));
        $this->assertSame(['0555 12 34 56'], $this->read('00213555123456'));
        // la barre dans le numero
        $this->assertSame(['0560 12 34 56', '0770 45 67 89'], $this->read('0560/ 123-456  *  0770/ 456-789'));
        $this->assertSame(['0555 12 34 56'], $this->read('05/55/12/34/56 /'));
        // un numero etranger, garde comme il est ecrit
        $this->assertSame(['+86 138 1234 5678'], $this->read('+86 138 1234 5678'));
        $this->assertSame('+8613812345678', PhoneNumbers::parse('+86 138 1234 5678')[0]['tel']);
    }

    public function test_names_stay_with_their_number_and_nothing_is_lost(): void
    {
        $this->assertSame(['0555 12 34 56 [KARIM]', '033 85 12 34 [FAX]'], $this->read('0555 12 34 56 KARIM / FAX 033 85 12 34'));
        // les noms devant, ou derriere
        $this->assertSame(['0555 12 34 56 [KARIM]', '0661 22 33 44 [ALI]'], $this->read('KARIM 0555123456 ALI 0661223344'));
        $this->assertSame(['0555 12 34 56 [KARIM]', '0661 22 33 44 [ALI]'], $this->read('0555123456 KARIM 0661223344 ALI'));
        $this->assertSame(['033 85 12 34 [35]'], $this->read('033 85 12 34/35'));
        // un chiffre en trop ou en moins : ce n'est pas a nous de le corriger
        $this->assertSame(['0555 12 34 567'], $this->read('0555 12 34 567'));
        $this->assertSame(['[VOIR COMPTABLE]'], $this->read('VOIR COMPTABLE'));
        // le meme numero ecrit deux fois, ou dans les deux champs
        $this->assertSame(['0555 12 34 56 [FAX]'], $this->read('0555123456 / 0555 12 34 56 FAX', '0555.12.34.56'));
        $this->assertSame([], $this->read(null, '', '0', ' / '));
    }

    public function test_the_number_searched_for_comes_first_and_is_marked(): void
    {
        $numbers = PhoneNumbers::parse('033 85 12 34 / 0555 12 34 56 / 0661 22 33 44');
        $this->assertSame('0661223344', PhoneNumbers::matchingFirst($numbers, ['066122'])[0]['tel']);
        $this->assertSame('033851234', PhoneNumbers::matchingFirst($numbers, ['benali'])[0]['tel']);
        $this->assertSame('<mark>0661 22</mark> 33 44', (string) Highlight::phone('0661 22 33 44', ['066122']));
        $this->assertSame('0661 22 33 44', (string) Highlight::phone('0661 22 33 44', ['amel']));
    }

    public function test_a_line_never_lets_html_through(): void
    {
        $this->assertSame('', (string) PhoneNumbers::line(null, ''));
        $line = (string) PhoneNumbers::line('0555 12 34 56 <b>x</b>');
        $this->assertStringContainsString('<span class="tel-no">0555 12 34 56</span>', $line);
        $this->assertStringNotContainsString('<b>', $line);
    }
}
