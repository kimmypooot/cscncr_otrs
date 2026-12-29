<?php

namespace App\Support;

use RuntimeException;

/**
 * Reads just enough of a PDF to put a page in front of it.
 *
 * The page is added the way the format itself allows, by appending to the file, so
 * every byte of the original stays as it was. Anything unusual throws: the caller
 * then shows the original.
 */
class PdfFile
{
    /** @var array<int, array{int, int, int}> Object number => [1, offset, generation] or [2, containing object, index]. */
    private array $objects = [];

    /** @var array<string, string> The newest trailer: key => value as written. */
    private array $trailer = [];

    private int $startxref;

    private bool $usesStreams = false;

    /** How many objects are being looked up inside one another. */
    private int $depth = 0;

    /** Far more than the index of any receipt, and little enough to hold. */
    private const MOST_BYTES = 20_000_000;

    public function __construct(private string $bytes)
    {
        // Offsets count from the header, and some files have a few bytes before it.
        $header = strpos(substr($bytes, 0, 1024), '%PDF-');

        if ($header === false) {
            throw new RuntimeException('Not a PDF.');
        }

        $this->bytes = substr($bytes, $header);

        if (! preg_match_all('/startxref\s+(\d+)/', $this->bytes, $found)) {
            throw new RuntimeException('No startxref.');
        }

        $this->startxref = (int) end($found[1]);
        $this->readSections();

        if (isset($this->trailer['Encrypt'])) {
            throw new RuntimeException('The PDF is encrypted.');
        }
    }

    /** @return string This file with the first page of a one-page FPDF document before its own. */
    public function withFirstPage(self $cover): string
    {
        $rootNumber = $this->reference($this->trailer['Root'] ?? '');
        $root = self::dictionary($this->object($rootNumber));
        $pagesNumber = $this->reference($root['Pages'] ?? '');
        $pages = self::dictionary($this->object($pagesNumber));
        $kids = trim($pages['Kids'] ?? '');

        if (! str_starts_with($kids, '[')) {
            $kids = trim($this->object($this->reference($kids)));
        }

        if (! str_starts_with($kids, '[') || ! ctype_digit($pages['Count'] ?? '')) {
            throw new RuntimeException('The page list cannot be read.');
        }

        $next = max((int) ($this->trailer['Size'] ?? 0), max(0, ...array_keys($this->objects)) + 1);
        $coverPages = $cover->reference(self::dictionary($cover->object($cover->reference($cover->trailer['Root'])))['Pages']);
        $new = [];
        $coverPage = null;

        foreach (array_keys($cover->objects) as $number) {
            if ($number === $coverPages || $number === 0) {
                continue;
            }

            $object = $cover->object($number);
            // A stream's bytes can look like anything, so only the part before it is renumbered.
            $split = strpos($object, 'stream');
            $head = $split === false ? $object : substr($object, 0, $split);
            $head = (string) preg_replace_callback(
                '/\b(\d+) 0 R\b/',
                fn (array $m): string => ((int) $m[1] === $coverPages ? $pagesNumber : $next + (int) $m[1]) . ' 0 R',
                $head,
            );

            if (preg_match('~/Type\s*/Catalog\b~', $head)) {
                continue;
            }

            if (preg_match('~/Type\s*/Page\b~', $head)) {
                $coverPage = $next + $number;
                // FPDF leaves the paper size to the page list, which is now another file's.
                $size = self::dictionary($cover->object($coverPages))['MediaBox'];
                $head = (string) preg_replace('~/Type\s*/Page\b~', '$0 /Rotate 0' . (str_contains($head, '/MediaBox') ? '' : " /MediaBox {$size}") . " /CropBox {$size}", $head, 1);
            }

            $new[$next + $number] = $head . ($split === false ? '' : substr($object, $split));
        }

        if ($coverPage === null) {
            throw new RuntimeException('The page to add is missing.');
        }

        $pages['Kids'] = "[{$coverPage} 0 R " . substr($kids, 1);
        $pages['Count'] = (string) ((int) $pages['Count'] + 1);
        $new[$pagesNumber] = self::write($pages);

        return $this->append($new);
    }

    /** @param  array<int, string>  $new */
    private function append(array $new): string
    {
        ksort($new);
        $out = rtrim($this->bytes, "\0") . "\n";
        $offsets = [];

        foreach ($new as $number => $object) {
            $generation = ($this->objects[$number][0] ?? 0) === 1 ? $this->objects[$number][2] : 0;
            $offsets[$number] = [strlen($out), $generation];
            $out .= "{$number} {$generation} obj\n" . trim($object, "\r\n") . "\nendobj\n";
        }

        $trailer = array_intersect_key($this->trailer, array_flip(['Root', 'Info', 'ID']));
        $trailer['Prev'] = (string) $this->startxref;
        $start = strlen($out);

        // A file must keep to the kind of index it started with.
        if ($this->usesStreams) {
            $self = max(0, ...array_keys($offsets)) + 1;
            $offsets[$self] = [$start, 0];
            $index = '';
            $rows = '';

            foreach ($offsets as $number => [$offset, $generation]) {
                $index .= "{$number} 1 ";
                $rows .= pack('CNn', 1, $offset, $generation);
            }

            $dictionary = self::write($trailer + [
                'Type' => '/XRef', 'Size' => (string) ($self + 1), 'W' => '[1 4 2]', 'Index' => "[{$index}]", 'Length' => (string) strlen($rows),
            ]);

            return $out . "{$self} 0 obj\n{$dictionary}\nstream\n{$rows}\nendstream\nendobj\nstartxref\n{$start}\n%%EOF\n";
        }

        $out .= "xref\n";

        foreach ($offsets as $number => [$offset, $generation]) {
            $out .= sprintf("%d 1\n%010d %05d n \n", $number, $offset, $generation);
        }

        $trailer['Size'] = (string) (max(0, ...array_keys($offsets)) + 1);

        return $out . "trailer\n" . self::write($trailer) . "\nstartxref\n{$start}\n%%EOF\n";
    }

    // ------------------------------------------------------------- the index

    /** Newest section first, so the first word on an object is the one that counts. */
    private function readSections(): void
    {
        $waiting = [$this->startxref];
        $seen = [];

        while ($waiting !== []) {
            $at = array_shift($waiting);

            if (isset($seen[$at])) {
                continue;
            }

            $seen[$at] = true;
            $at += strspn($this->bytes, "\0\t\n\f\r ", $at);
            $isTable = substr($this->bytes, $at, 4) === 'xref';
            $trailer = $isTable ? $this->readTable($at + 4) : $this->readStream($at);

            if (count($seen) === 1) {
                $this->trailer = $trailer;
                $this->usesStreams = ! $isTable;
            }

            foreach (['XRefStm', 'Prev'] as $key) {
                if (ctype_digit($trailer[$key] ?? '')) {
                    $waiting[] = (int) $trailer[$key];
                }
            }
        }
    }

    /** @return array<string, string> */
    private function readTable(int $at): array
    {
        while (preg_match('/\G\s*(\d+)\s+(\d+)\s*(?=\d{10}|\d+\s+\d+|trailer)/', $this->bytes, $m, 0, $at)) {
            $at += strlen($m[0]);

            for ($i = 0; $i < (int) $m[2]; $i++) {
                if (! preg_match('/\G\s*(\d{10})\s+(\d{5})\s+([nf])/', $this->bytes, $entry, 0, $at)) {
                    throw new RuntimeException('The index cannot be read.');
                }

                $at += strlen($entry[0]);

                // Freed objects are kept too, so an older section cannot bring them back.
                $this->objects[(int) $m[1] + $i] ??= [$entry[3] === 'n' ? 1 : 0, (int) $entry[1], (int) $entry[2]];
            }
        }

        if (! preg_match('/\G\s*trailer\s*/', $this->bytes, $m, 0, $at)) {
            throw new RuntimeException('No trailer.');
        }

        return self::dictionary(substr($this->bytes, $at + strlen($m[0]), self::end($this->bytes, $at + strlen($m[0])) - $at - strlen($m[0])));
    }

    /** @return array<string, string> */
    private function readStream(int $at): array
    {
        $object = $this->objectAt($at);
        $dictionary = self::dictionary($object);

        if (($dictionary['Type'] ?? '') !== '/XRef') {
            throw new RuntimeException('The index is not where the file says.');
        }

        $rows = $this->decode($object);
        [$a, $b, $c] = array_map(intval(...), preg_split('/\s+/', trim($dictionary['W'], '[] ')) ?: []) + [0, 0, 0];
        $index = array_map(intval(...), preg_split('/\s+/', trim($dictionary['Index'] ?? "0 {$dictionary['Size']}", "[] \r\n")) ?: []);
        $number = fn (string $bytes): int => (int) hexdec(bin2hex($bytes));
        $row = 0;

        if (min($a, $b, $c) < 0 || $b < 1) {
            throw new RuntimeException('The index has no offsets.');
        }

        foreach (array_chunk($index, 2) as [$first, $count]) {
            for ($i = 0; $i < $count; $i++, $row++) {
                $entry = substr($rows, $row * ($a + $b + $c), $a + $b + $c);

                if (strlen($entry) < $a + $b + $c) {
                    throw new RuntimeException('The index is too short.');
                }

                $this->objects[$first + $i] ??= [
                    $a === 0 ? 1 : $number(substr($entry, 0, $a)),
                    $number(substr($entry, $a, $b)),
                    $c === 0 ? 0 : $number(substr($entry, $a + $b, $c)),
                ];
            }
        }

        return $dictionary;
    }

    // -------------------------------------------------------------- objects

    private function reference(string $value): int
    {
        return preg_match('/^\s*(\d+)\s+\d+\s+R\s*$/', $value, $m)
            ? (int) $m[1]
            : throw new RuntimeException('A reference was expected.');
    }

    /** What is between "obj" and "endobj". */
    private function object(int $number): string
    {
        // A broken file can have an object that needs itself.
        if ($this->depth >= 5) {
            throw new RuntimeException('Objects refer to each other without end.');
        }

        $this->depth++;

        try {
            return $this->find($number);
        } finally {
            $this->depth--;
        }
    }

    private function find(int $number): string
    {
        [$kind, $where, $index] = $this->objects[$number] ?? [0, 0, 0];

        if ($kind === 1) {
            return $this->objectAt($where, $number);
        }

        if ($kind !== 2 || ($this->objects[$where][0] ?? 0) !== 1) {
            throw new RuntimeException("Object {$number} is missing.");
        }

        $container = $this->objectAt($this->objects[$where][1], $where);
        $content = $this->decode($container);
        $first = (int) self::dictionary($container)['First'];
        $header = preg_split('/\s+/', trim(substr($content, 0, $first))) ?: [];

        if ((int) ($header[$index * 2] ?? -1) !== $number) {
            throw new RuntimeException("Object {$number} is not where the file says.");
        }

        $at = $first + (int) $header[$index * 2 + 1];

        return substr($content, $at, self::end($content, $at) - $at);
    }

    private function objectAt(int $at, ?int $number = null): string
    {
        if (! preg_match('/\G\s*(\d+)\s+\d+\s+obj\b\s*/', $this->bytes, $m, 0, $at) || ($number !== null && (int) $m[1] !== $number)) {
            throw new RuntimeException('An object is not where the file says.');
        }

        $start = $at + strlen($m[0]);
        $end = self::end($this->bytes, $start);

        if (! preg_match('/\G\s*stream(\r\n|\n|\r)/', $this->bytes, $m, 0, $end)) {
            return substr($this->bytes, $start, $end - $start);
        }

        $length = self::dictionary(substr($this->bytes, $start, $end - $start))['Length'] ?? '';
        $length = ctype_digit($length) ? (int) $length : (int) $this->object($this->reference($length));

        return substr($this->bytes, $start, $end - $start) . "\nstream\n" . substr($this->bytes, $end + strlen($m[0]), $length) . "\nendstream";
    }

    /** The contents of a stream object, for the two ways an index is ever stored. */
    private function decode(string $object): string
    {
        $end = self::end($object, 0);
        $dictionary = self::dictionary(substr($object, 0, $end));
        $data = substr($object, $end + strlen("\nstream\n"), -strlen("\nendstream"));
        $filter = trim($dictionary['Filter'] ?? '', "[] \r\n");

        if ($filter === '') {
            return $data;
        }

        $data = $filter === '/FlateDecode' ? @gzuncompress($data, self::MOST_BYTES) : false;

        if ($data === false) {
            throw new RuntimeException('A stream cannot be read.');
        }

        $options = isset($dictionary['DecodeParms']) ? self::dictionary(trim($dictionary['DecodeParms'], "[] \r\n")) : [];

        return (int) ($options['Predictor'] ?? 1) < 10 ? $data : self::unpredict($data, (int) ($options['Columns'] ?? 1));
    }

    /** Undo PNG row filters. An index has one byte per column. */
    private static function unpredict(string $data, int $columns): string
    {
        if ($columns < 1 || $columns > 64) {
            throw new RuntimeException('The index has an unlikely width.');
        }

        $out = '';
        $above = array_fill(0, $columns, 0);

        foreach (str_split($data, $columns + 1) as $line) {
            $row = array_values(unpack('C*', $line) ?: []);
            $filter = array_shift($row);

            foreach ($row as $i => $byte) {
                $left = $i > 0 ? $row[$i - 1] : 0;
                $corner = $i > 0 ? $above[$i - 1] : 0;
                $guess = $left + $above[$i] - $corner;
                $row[$i] = ($byte + match ($filter) {
                    0       => 0,
                    1       => $left,
                    2       => $above[$i],
                    3       => intdiv($left + $above[$i], 2),
                    4       => match (min(abs($guess - $left), abs($guess - $above[$i]), abs($guess - $corner))) {
                        abs($guess - $left)      => $left,
                        abs($guess - $above[$i]) => $above[$i],
                        default                  => $corner,
                    },
                    default => throw new RuntimeException('Unknown row filter.'),
                }) & 255;
            }

            $out .= pack('C*', ...$row);
            $above = $row + $above;
        }

        return $out;
    }

    // --------------------------------------------------------------- syntax

    /** @return array<string, string> The top level of a dictionary, each value as written. */
    private static function dictionary(string $text): array
    {
        $at = strspn($text, "\0\t\n\f\r ");

        if (substr($text, $at, 2) !== '<<') {
            throw new RuntimeException('A dictionary was expected.');
        }

        $at += 2;
        $values = [];

        while (true) {
            $at = self::skip($text, $at);

            if (substr($text, $at, 2) === '>>') {
                return $values;
            }

            $end = self::end($text, $at);
            $key = substr($text, $at + 1, $end - $at - 1);
            $at = self::skip($text, $end);
            // "12 0 R" is one value.
            $end = preg_match('/\G\d+\s+\d+\s+R\b/', $text, $m, 0, $at) ? $at + strlen($m[0]) : self::end($text, $at);
            $values[$key] = substr($text, $at, $end - $at);
            $at = $end;
        }
    }

    /** @param  array<string, string>  $values */
    private static function write(array $values): string
    {
        return '<< ' . implode(' ', array_map(fn (string $key, string $value): string => "/{$key} {$value}", array_keys($values), $values)) . ' >>';
    }

    /** Past spaces and comments. */
    private static function skip(string $text, int $at): int
    {
        return preg_match('/\G(?:[\0\s]+|%[^\r\n]*)+/', $text, $m, 0, $at) ? $at + strlen($m[0]) : $at;
    }

    /** Where the value starting here ends. */
    private static function end(string $text, int $at): int
    {
        $depth = 0;

        do {
            $at = self::skip($text, $at);

            if (! preg_match('~\G(?:<<|>>|\[|\]|<[0-9A-Fa-f\s]*>|/[^\0\s()<>\[\]{}/%]*|[^\0\s()<>\[\]{}/%]+|\()~', $text, $m, 0, $at)) {
                throw new RuntimeException('The PDF cannot be read.');
            }

            $at += strlen($m[0]);
            $depth += match ($m[0]) {
                '<<', '[' => 1,
                '>>', ']' => -1,
                default => 0,
            };

            if ($m[0] === '(') {
                for ($open = 1; $open > 0; $at++) {
                    $char = $text[$at] ?? throw new RuntimeException('A text never ends.');
                    $at += $char === '\\' ? 1 : 0;
                    $open += match ($char) {
                        '(' => 1, ')' => -1, default => 0
                    };
                }
            }
        } while ($depth > 0);

        return $at;
    }
}
