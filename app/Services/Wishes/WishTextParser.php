<?php

namespace App\Services\Wishes;

use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * "Als Text eintragen": turns free text from the paper list into wishes, without any AI service.
 *
 *   "Bajram arbeitet am 12. Frühdienst, am 15. ist er in der Schule, am 20. hat er frei.
 *    Lena 22.–24. Urlaub. Murat jeden Montag Büro."
 *
 * Understands German and English: names (first name, last name or both – "er/sie" keeps the last person),
 * dates ("am 12.", "12.12.", "vom 7. bis 11.", "22.–24.", "jeden Montag") and kinds (Früh, Spät, EG früh/spät,
 * SLK, frei, Urlaub, Schule, Fortbildung, Büro). Returns one row per wish for a preview; nothing is saved here.
 */
class WishTextParser
{
    /** kind => keyword patterns (on ASCII-folded, lower-case text) – first match in this order wins */
    private const KINDS = [
        'vacation' => ['urlaub\w*', 'vacation', 'holidays?', 'leave'],
        'school' => ['\w*schule\w*', 'school', 'sch'],
        'training' => ['fortbildung\w*', 'schulung\w*', 'training', 'kurs\w*', 'seminar\w*'],
        'office' => ['buero\w*', 'buro\w*', 'office'],
        'off' => ['frei(?!tag)\w*', 'wunschfrei', 'free', 'off', 'day off'],
        'slk' => ['slk'],
        'early' => ['frueh\w*', 'fruh\w*', 'early', 'morning', 'v[123]', 'veg'],
        'late' => ['spaet\w*', 'spat\w*', 'late', 'evening', 's[123]', 'seg'],
    ];

    private const WEEKDAYS = [
        1 => ['montag', 'monday', 'mo'], 2 => ['dienstag', 'tuesday', 'di'], 3 => ['mittwoch', 'wednesday', 'mi'],
        4 => ['donnerstag', 'thursday', 'do'], 5 => ['freitag', 'friday', 'fr'], 6 => ['samstag', 'saturday', 'sa'],
        7 => ['sonntag', 'sunday', 'so'],
    ];

    /** @var Collection<int, Employee> */
    private Collection $employees;

    private CarbonImmutable $month;

    /**
     * @param  Collection<int, Employee>  $employees  active employees
     * @return list<array{text: string, employee_id: ?int, employee: ?string, option: ?string, start_date: ?string, end_date: ?string, problem: ?string}>
     */
    public function parse(string $text, CarbonImmutable $month, Collection $employees): array
    {
        $this->employees = $employees->values();
        $this->month = $month->startOfMonth();

        $rows = [];
        $person = null; // the last person named – "er / sie" and later parts refer to them

        foreach ($this->segments($text) as [$line, $segment]) {
            if ($line !== ($lastLine ?? null)) {
                $person = null; // a new line starts without a person; within a line "er / sie" keeps it
                $lastLine = $line;
            }
            foreach ($this->splitByPerson($segment) as [$part, $found]) {
                if ($found === 'ambiguous') {
                    $rows[] = $this->problem($segment, 'ambiguous_name');
                    $person = null;

                    continue;
                }
                $person = $found ?? $person;
                $rows = [...$rows, ...$this->rowsFor($part, $person, $segment)];
            }
        }

        return $rows;
    }

    /**
     * Parts of the text with their line number: lines, ";", commas that are not followed by a number
     * ("am 3., 4. und 5." stays together) and sentence ends after a word ("… frei. Lena …", not "am 12. Früh").
     *
     * @return list<array{0: int, 1: string}>
     */
    private function segments(string $text): array
    {
        $text = str_replace(["\r", '–', '—', '−'], ['', '-', '-', '-'], $text);
        $out = [];
        foreach (explode("\n", $text) as $line => $content) {
            foreach (preg_split('/;|,(?!\s*\d)|(?<=[a-zäöüß])\.\s+/u', $content) ?: [] as $part) {
                if (trim($part) !== '') {
                    $out[] = [$line, trim($part)];
                }
            }
        }

        return $out;
    }

    /**
     * A segment can name several people ("Lena Urlaub Murat Büro"): cut it in front of each name.
     *
     * @return list<array{0: string, 1: Employee|string|null}>
     */
    private function splitByPerson(string $segment): array
    {
        $folded = $this->fold($segment);
        $hits = [];
        foreach ($this->employees as $e) {
            $first = $this->fold($e->first_name);
            $last = $this->fold($e->last_name);
            foreach (["$first $last", $last, $first] as $i => $name) {
                if ($name === '' || ! preg_match_all('/(?<![a-z])'.preg_quote($name, '/').'(?![a-z])/', $folded, $m, PREG_OFFSET_CAPTURE)) {
                    continue;
                }
                foreach ($m[0] as [$word, $pos]) {
                    $hits[] = ['pos' => $pos, 'len' => strlen($word), 'employee' => $e, 'full' => $i === 0, 'first' => $i === 2];
                }
            }
        }
        if ($hits === []) {
            return [[$folded, null]];
        }

        // per position: the full name wins; a first name shared by several people is ambiguous
        usort($hits, fn ($a, $b) => [$a['pos'], -$a['len']] <=> [$b['pos'], -$b['len']]);
        $people = [];
        $end = -1;
        foreach ($hits as $hit) {
            if ($hit['pos'] < $end) {
                continue; // part of a longer match ("Katrin Albrecht")
            }
            $same = collect($hits)->where('pos', $hit['pos'])->where('len', $hit['len']);
            $who = $same->count() > 1 ? 'ambiguous' : $hit['employee'];
            $people[] = ['pos' => $hit['pos'], 'who' => $who];
            $end = $hit['pos'] + $hit['len'];
        }

        $out = [];
        foreach ($people as $n => $p) {
            $from = $n === 0 ? 0 : $p['pos'];
            $to = $people[$n + 1]['pos'] ?? strlen($folded);
            // keep text before the first name with the first person ("am 12. Früh Bajram")
            $out[] = [trim(substr($folded, $from, $to - $from)), $p['who']];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function rowsFor(string $folded, ?Employee $person, string $part): array
    {
        $kind = $this->kind($folded);
        $dates = $this->dates($folded);

        if ($dates === [] && $kind === null) {
            return $person ? [] : [$this->problem($part, 'not_understood')]; // e.g. just a name
        }
        if (! $person) {
            return [$this->problem($part, 'no_name')];
        }
        if ($kind === null) {
            return [$this->problem($part, 'no_kind', $person)];
        }
        if ($dates === []) {
            return [$this->problem($part, 'no_date', $person, $kind)];
        }

        $rows = [];
        foreach ($dates as [$start, $end]) {
            if ($start === null) {
                $rows[] = $this->problem($part, 'bad_date', $person, $kind);

                continue;
            }
            // vacation / day off keep a range; everything else is one wish per day
            if (in_array($kind, ['vacation', 'off'], true)) {
                $rows[] = $this->row($part, $person, $kind, $start, $end);
            } else {
                for ($d = $start; $d <= $end; $d = $d->addDay()) {
                    $rows[] = $this->row($part, $person, $kind, $d, $d);
                }
            }
        }

        return $rows;
    }

    private function kind(string $folded): ?string
    {
        $eg = (bool) preg_match('/(?<![a-z])(eg|ege|erdgeschoss|ground floor)(?![a-z])/', $folded);
        foreach (self::KINDS as $kind => $patterns) {
            foreach ($patterns as $pattern) {
                if (preg_match('/(?<![a-z0-9])'.$pattern.'(?![a-z0-9])/', $folded)) {
                    return $eg && in_array($kind, ['early', 'late'], true) ? 'ege_'.$kind : $kind;
                }
            }
        }

        return null;
    }

    /**
     * @return list<array{0: ?CarbonImmutable, 1: ?CarbonImmutable}> [start, end]; [null, null] for an impossible date
     */
    private function dates(string $folded): array
    {
        $text = preg_replace('/\d{1,2}:\d{2}/', ' ', $folded); // times
        $text = preg_replace('/(?<![a-z])(v[123]|s[123]|veg|seg|slk)(?![a-z0-9])/', ' ', $text); // shift codes
        $found = [];

        // ranges: "vom 7. bis 11.", "22.-24.", "22.12.-03.01."
        $text = preg_replace_callback(
            '/(?:vom|von|from|ab)?\s*(\d{1,2})\.?(?:(\d{1,2})\.)?(?:\d{2,4})?\s*(?:-|bis|to|until|till)\s*(\d{1,2})\.?(?:(\d{1,2})\.?)?(?:\d{2,4})?/',
            function ($m) use (&$found) {
                $start = $this->date((int) $m[1], ($m[2] ?? '') !== '' ? (int) $m[2] : null);
                $end = $this->date((int) $m[3], ($m[4] ?? '') !== '' ? (int) $m[4] : (($m[2] ?? '') !== '' ? (int) $m[2] : null));
                if ($start && $end && $end < $start) {
                    $end = $end->addMonthNoOverflow(); // "27.-07." runs into the next month
                }
                $found[] = $start && $end ? [$start, $end] : [null, null];

                return ' ';
            },
            $text,
        );

        // weekdays: "jeden Montag", "montags", "every Monday"
        foreach (self::WEEKDAYS as $iso => $names) {
            $long = array_slice($names, 0, 2);
            if (preg_match('/(?<![a-z])('.implode('|', $long).')s?(?![a-z])/', $text)) {
                for ($d = $this->month; $d->month === $this->month->month; $d = $d->addDay()) {
                    if ($d->isoWeekday() === $iso) {
                        $found[] = [$d, $d];
                    }
                }
                $text = preg_replace('/(?<![a-z])('.implode('|', $long).')s?(?![a-z])/', ' ', $text);
            }
        }

        // single days: "12.12.", "am 12.", "the 12th", "12"
        preg_match_all('/(\d{1,2})\.(\d{1,2})\.(?:\d{2,4})?|(?<![\d.])(\d{1,2})(?:\.|st|nd|rd|th)?(?![\d%:])/', $text, $matches, PREG_SET_ORDER);
        foreach ($matches as $m) {
            $date = ($m[1] ?? '') !== '' ? $this->date((int) $m[1], (int) $m[2]) : $this->date((int) $m[3], null);
            $found[] = $date ? [$date, $date] : [null, null];
        }

        return $found;
    }

    /** Day (and month) → date in the planned month; a month before it means next year (e.g. 03.01. in December). */
    private function date(int $day, ?int $month): ?CarbonImmutable
    {
        $month ??= $this->month->month;
        if ($month < 1 || $month > 12) {
            return null;
        }
        $year = $this->month->year + ($month < $this->month->month && $this->month->month >= 11 ? 1 : 0);
        if ($day < 1 || $day > CarbonImmutable::create($year, $month, 1)->daysInMonth) {
            return null;
        }

        return CarbonImmutable::create($year, $month, $day);
    }

    private function row(string $text, Employee $person, string $kind, CarbonImmutable $start, CarbonImmutable $end): array
    {
        return [
            'text' => $text,
            'employee_id' => $person->id,
            'employee' => $person->first_name.' '.$person->last_name,
            'option' => $kind,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'problem' => null,
        ];
    }

    private function problem(string $text, string $problem, ?Employee $person = null, ?string $kind = null): array
    {
        return [
            'text' => $text,
            'employee_id' => $person?->id,
            'employee' => $person ? $person->first_name.' '.$person->last_name : null,
            'option' => $kind,
            'start_date' => null,
            'end_date' => null,
            'problem' => $problem,
        ];
    }

    /** lower case, ASCII (ä → ae, ß → ss) – so "Früh", "Frueh" and "fruh" all match */
    private function fold(string $text): string
    {
        return Str::lower(Str::ascii($text, 'de'));
    }
}
