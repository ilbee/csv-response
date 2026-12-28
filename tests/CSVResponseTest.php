<?php

namespace Ilbee\CSVResponse\Tests;

use Ilbee\CSVResponse\CSVResponse;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Ilbee\CSVResponse\CSVResponse
 */
class CSVResponseTest extends TestCase
{
    /** @var bool */
    private static $invoked = false;

    protected function getData(): array
    {
        $data = [];
        $data[] = [
            'firstName' => 'Marcel',
            'lastName' => 'TOTO',
        ];
        $data[] = [
            'firstName' => 'Maurice',
            'lastName' => 'TATA',
        ];
        return $data;
    }

    public function testResponse(): void
    {
        // Defaults to semicolon separator.
        $response = new CSVResponse($this->getData());
        $this->assertSame(
            "firstName;lastName\nMarcel;TOTO\nMaurice;TATA\n",
            $response->getContent()
        );
        // Use a comma to separate values.
        $response = new CSVResponse($this->getData(), 'my-file-name.csv', CSVResponse::COMMA);
        $this->assertSame(
            "firstName,lastName\nMarcel,TOTO\nMaurice,TATA\n",
            $response->getContent()
        );
        $this->assertEquals(
            'text/csv',
            $response->headers->get('content-type')
        );
        $this->assertEquals(
            'attachment; filename=my-file-name.csv',
            $response->headers->get('content-disposition')
        );
    }

    public function testDateTime(): void
    {
        $now = new \DateTime();
        $response = new CSVResponse([
            ['datetime' => $now],
        ]);
        $this->assertStringContainsString(
            $now->format('Y-m-d H:i:s'),
            $response->getContent()
        );
    }

    public function testDateTimeImmutable(): void
    {
        $now = new \DateTimeImmutable();
        $response = new CSVResponse([
            ['datetime' => $now],
        ]);
        $this->assertStringContainsString(
            $now->format('Y-m-d H:i:s'),
            $response->getContent()
        );
    }

    public function testNullValue(): void
    {
        $response = new CSVResponse([
            ['name' => 'Marcel', 'email' => null],
        ]);
        $this->assertSame(
            "name;email\nMarcel;\n",
            $response->getContent()
        );
    }

    public function testBooleanValues(): void
    {
        $response = new CSVResponse([
            ['name' => 'Marcel', 'active' => true, 'deleted' => false],
        ]);
        $this->assertSame(
            "name;active;deleted\nMarcel;true;false\n",
            $response->getContent()
        );
    }

    public function testBomDisabledByDefault(): void
    {
        $response = new CSVResponse($this->getData());
        $this->assertStringStartsNotWith("\xEF\xBB\xBF", $response->getContent());
    }

    public function testBomEnabled(): void
    {
        $response = new CSVResponse($this->getData(), null, CSVResponse::SEMICOLON, true);
        $content = $response->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        // Content after BOM is the normal CSV
        $this->assertSame(
            "\xEF\xBB\xBF" . "firstName;lastName\nMarcel;TOTO\nMaurice;TATA\n",
            $content
        );
    }

    public function testCustomDateFormat(): void
    {
        $now = new \DateTime('2025-06-15 14:30:00');
        $response = new CSVResponse(
            [['datetime' => $now]],
            null,
            CSVResponse::SEMICOLON,
            false,
            'd/m/Y'
        );
        $this->assertSame(
            "datetime\n15/06/2025\n",
            $response->getContent()
        );
    }

    public function testDefaultDateFormatUnchanged(): void
    {
        $now = new \DateTime('2025-06-15 14:30:00');
        $response = new CSVResponse([
            ['datetime' => $now],
        ]);
        $this->assertStringContainsString(
            '2025-06-15 14:30:00',
            $response->getContent()
        );
    }

    public function testHeadersIncludedByDefault(): void
    {
        $response = new CSVResponse($this->getData());
        $this->assertSame(
            "firstName;lastName\nMarcel;TOTO\nMaurice;TATA\n",
            $response->getContent()
        );
    }

    public function testHeadersDisabled(): void
    {
        $response = new CSVResponse(
            $this->getData(),
            null,
            CSVResponse::SEMICOLON,
            false,
            'Y-m-d H:i:s',
            false
        );
        $this->assertSame(
            "Marcel;TOTO\nMaurice;TATA\n",
            $response->getContent()
        );
    }

    public function testIterableWithGenerator(): void
    {
        $generator = function () {
            yield ['firstName' => 'Marcel', 'lastName' => 'TOTO'];
            yield ['firstName' => 'Maurice', 'lastName' => 'TATA'];
        };

        $response = new CSVResponse($generator());
        $this->assertSame(
            "firstName;lastName\nMarcel;TOTO\nMaurice;TATA\n",
            $response->getContent()
        );
    }

    public function testIterableWithArrayIterator(): void
    {
        $iterator = new \ArrayIterator([
            ['firstName' => 'Marcel', 'lastName' => 'TOTO'],
            ['firstName' => 'Maurice', 'lastName' => 'TATA'],
        ]);

        $response = new CSVResponse($iterator);
        $this->assertSame(
            "firstName;lastName\nMarcel;TOTO\nMaurice;TATA\n",
            $response->getContent()
        );
    }

    public function testFormulaInjectionSanitized(): void
    {
        $data = [
            ['name' => '=CMD|"/C calc"!A0', 'email' => 'test@test.com'],
            ['name' => '+SUM(A1:A2)', 'email' => '-data'],
            ['name' => '@import', 'email' => "\tmalicious"],
        ];

        $response = new CSVResponse($data);
        $content = $response->getContent();

        $this->assertStringContainsString("'=CMD", $content);
        $this->assertStringContainsString("'+SUM", $content);
        $this->assertStringContainsString("'-data", $content);
        $this->assertStringContainsString("'@import", $content);
        $this->assertStringNotContainsString(";=CMD", $content);
        $this->assertStringNotContainsString(";+SUM", $content);
        $this->assertStringNotContainsString(";@import", $content);
    }

    /**
     * @dataProvider signedValuesProvider
     */
    public function testOnlySignedNumbersAreNotPrefixed(string $value, string $expected): void
    {
        $response = new CSVResponse([['value' => $value]]);
        $this->assertSame("value\n" . $expected . "\n", $response->getContent());
    }

    public function signedValuesProvider(): array
    {
        return [
            'negative integer' => ['-3', '-3'],
            'negative decimal' => ['-12.5', '-12.5'],
            'explicit plus' => ['+3', '+3'],
            'no leading digit' => ['-.5', '-.5'],
            'exponent' => ['-1.2e5', '-1.2e5'],
            'signed exponent' => ['-1.2E-5', '-1.2E-5'],
            'expression' => ['-1+1', "'-1+1"],
            'function call' => ['-SUM(A1)', "'-SUM(A1)"],
            'cell reference' => ['+A1', "'+A1"],
            'double sign' => ['--1', "'--1"],
            'sign only' => ['-', "'-"],
            'percentage' => ['-5%', "'-5%"],
            'number then DDE' => ["-1|cmd", "'-1|cmd"],
            'trailing line break' => ["-1\n", "\"'-1\n\""],
            'leading tab' => ["\t-1", "\"'\t-1\""],
            'number then formula line' => ["-1\n=1+1", "\"'-1\n'=1+1\""],
            'equals number' => ['=1', "'=1"],
        ];
    }

    public function testFormulaInjectionSanitizationDisabled(): void
    {
        $data = [
            ['name' => '=SUM(A1:A2)'],
        ];

        $response = new CSVResponse(
            $data,
            null,
            CSVResponse::SEMICOLON,
            false,
            'Y-m-d H:i:s',
            true,
            false
        );
        $content = $response->getContent();

        $this->assertStringContainsString('=SUM(A1:A2)', $content);
        $this->assertStringNotContainsString("'=SUM", $content);
    }

    public function testSafeValuesNotPrefixed(): void
    {
        $data = [
            ['name' => 'Marcel', 'amount' => '100'],
        ];

        $response = new CSVResponse($data);
        $content = $response->getContent();

        $this->assertStringContainsString('Marcel', $content);
        $this->assertStringNotContainsString("'Marcel", $content);
        $this->assertStringNotContainsString("'100", $content);
    }

    public function testNestedArrayThrowsException(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Nested arrays are not supported');
        new CSVResponse([
            ['name' => 'Marcel', 'tags' => ['a', 'b']],
        ]);
    }

    public function testCallableDataSource(): void
    {
        $callable = function () {
            return [
                ['firstName' => 'Marcel', 'lastName' => 'TOTO'],
                ['firstName' => 'Maurice', 'lastName' => 'TATA'],
            ];
        };
        $response = new CSVResponse($callable);
        $this->assertSame(
            "firstName;lastName\nMarcel;TOTO\nMaurice;TATA\n",
            $response->getContent()
        );
    }

    /**
     * @dataProvider untrustedCallableProvider
     * @param mixed $data
     */
    public function testStringsAndStaticMethodsAreNotInvoked($data): void
    {
        self::$invoked = false;

        try {
            new CSVResponse($data);
            $this->fail('An exception was expected.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Wrap function names and static methods in a closure', $e->getMessage());
        }

        $this->assertFalse(self::$invoked);
    }

    public function untrustedCallableProvider(): array
    {
        return [
            'function name' => ['phpversion'],
            'static method string' => [self::class . '::staticRows'],
            'static method array' => [[self::class, 'staticRows']],
            'decoded JSON' => [json_decode((string) json_encode([self::class, 'staticRows']), true)],
            'not callable' => [['foo', 'bar']],
        ];
    }

    public function testUntrustedClassNameIsNotAutoloaded(): void
    {
        $loaded = [];
        $autoloader = function (string $class) use (&$loaded): void {
            $loaded[] = $class;
        };
        spl_autoload_register($autoloader, true, true);

        try {
            new CSVResponse(['Untrusted\ClassName', 'run']);
            $this->fail('An exception was expected.');
        } catch (\InvalidArgumentException $e) {
            $this->assertNotContains('Untrusted\ClassName', $loaded);
        } finally {
            spl_autoload_unregister($autoloader);
        }
    }

    public function testSupportedCallables(): void
    {
        $invokable = new class {
            public function __invoke(): array
            {
                return [['a' => 'x']];
            }
        };

        $callables = [
            [$this, 'rows'],
            $invokable,
            \Closure::fromCallable([self::class, 'staticRows']),
        ];
        foreach ($callables as $callable) {
            $this->assertSame("a\nx\n", (new CSVResponse($callable))->getContent());
        }
    }

    public function rows(): array
    {
        return [['a' => 'x']];
    }

    public static function staticRows(): array
    {
        self::$invoked = true;

        return [['a' => 'x']];
    }

    public function testCallableReturningNonIterableThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The callable must return an iterable.');
        new CSVResponse(function () {
            return 'not iterable';
        });
    }

    public function testFileNameSanitizesHeaderInjection(): void
    {
        $response = new CSVResponse(
            $this->getData(),
            "evil.csv\"\r\nX-Injected: true"
        );
        $disposition = $response->headers->get('content-disposition');
        $this->assertStringNotContainsString("\r", $disposition);
        $this->assertStringNotContainsString("\n", $disposition);
        $this->assertStringNotContainsString('"evil.csv"', $disposition);
    }

    public function testFileNameSanitizesPathTraversal(): void
    {
        $response = new CSVResponse(
            $this->getData(),
            '../../etc/passwd'
        );
        $this->assertEquals(
            'attachment; filename=passwd',
            $response->headers->get('content-disposition')
        );
    }

    public function testFileNameFallbackOnEmpty(): void
    {
        $response = new CSVResponse(
            $this->getData(),
            "\r\n"
        );
        $this->assertEquals(
            'attachment; filename=CSVExport.csv',
            $response->headers->get('content-disposition')
        );
    }

    public function testObjectWithToStringIsConverted(): void
    {
        $obj = new class {
            public function __toString(): string
            {
                return 'string-value';
            }
        };

        $response = new CSVResponse([
            ['name' => 'Marcel', 'value' => $obj],
        ]);
        $this->assertStringContainsString('string-value', $response->getContent());
    }

    public function testObjectWithoutToStringThrowsException(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('cannot be converted to string');

        new CSVResponse([
            ['name' => 'Marcel', 'value' => new \stdClass()],
        ]);
    }

    public function testFormulaInjectionInHeaders(): void
    {
        $data = [
            ['=CMD' => 'value1', '+SUM' => 'value2', '@import' => 'value3'],
        ];

        $response = new CSVResponse($data);
        $content = $response->getContent();

        $this->assertStringContainsString("'=CMD", $content);
        $this->assertStringContainsString("'+SUM", $content);
        $this->assertStringContainsString("'@import", $content);
    }

    public function testMaxRowsAllowsDataWithinLimit(): void
    {
        $response = new CSVResponse(
            $this->getData(),
            null,
            CSVResponse::SEMICOLON,
            false,
            'Y-m-d H:i:s',
            true,
            true,
            10
        );
        $this->assertSame(
            "firstName;lastName\nMarcel;TOTO\nMaurice;TATA\n",
            $response->getContent()
        );
    }

    public function testMaxRowsThrowsWhenExceeded(): void
    {
        $this->expectException(\OverflowException::class);
        $this->expectExceptionMessage('maximum allowed number of rows (1)');

        new CSVResponse(
            $this->getData(),
            null,
            CSVResponse::SEMICOLON,
            false,
            'Y-m-d H:i:s',
            true,
            true,
            1
        );
    }

    public function testMaxRowsNullMeansNoLimit(): void
    {
        $response = new CSVResponse($this->getData());
        $this->assertSame(
            "firstName;lastName\nMarcel;TOTO\nMaurice;TATA\n",
            $response->getContent()
        );
    }

    public function testBackslashCannotBreakOutOfEnclosure(): void
    {
        $response = new CSVResponse([
            ['a' => 'ok', 'b' => 'x\";=1+1'],
        ]);
        $this->assertSame(
            "a;b\nok;\"x\\\"\";'=1+1\"\n",
            $response->getContent()
        );
    }

    public function testBackslashCannotInjectRow(): void
    {
        $response = new CSVResponse([
            ['a' => 'ok', 'b' => "x\\\"\nINJECTED;ROW"],
        ]);
        $this->assertSame(
            "a;b\nok;\"x\\\"\"\nINJECTED;ROW\"\n",
            $response->getContent()
        );
    }

    public function testStringableObjectIsSanitized(): void
    {
        $obj = new class {
            public function __toString(): string
            {
                return '=HYPERLINK("http://evil")';
            }
        };

        $response = new CSVResponse([['value' => $obj]]);
        $this->assertSame(
            "value\n\"'=HYPERLINK(\"\"http://evil\"\")\"\n",
            $response->getContent()
        );
    }

    public function testForeignSeparatorIsEnclosed(): void
    {
        $response = new CSVResponse([['a' => 'x,=1+1']]);
        $this->assertSame("a\n\"x,'=1+1\"\n", $response->getContent());

        $response = new CSVResponse([['a' => 'x;=1+1']], null, CSVResponse::COMMA);
        $this->assertSame("a\n\"x;'=1+1\"\n", $response->getContent());
    }

    /**
     * @dataProvider embeddedCellProvider
     */
    public function testFormulaCannotStartACellWithAnotherSeparator(string $value, string $expected): void
    {
        $response = new CSVResponse([['id' => '1', 'name' => $value]]);
        $this->assertSame("id;name\n1;\"" . $expected . "\"\n", $response->getContent());
    }

    public function embeddedCellProvider(): array
    {
        return [
            'comma' => ['foo,=1+1,bar', "foo,'=1+1,bar"],
            'semicolon' => ['foo;=1+1;bar', "foo;'=1+1;bar"],
            'tab' => ["foo\t=1+1", "foo\t'=1+1"],
            'line feed' => ["foo\n=1+1\nbar", "foo\n'=1+1\nbar"],
            'carriage return' => ["foo\r\n@SUM(A1)", "foo\r\n'@SUM(A1)"],
            'consecutive separators' => ['foo,,+A1', "foo,,'+A1"],
            'quoted formula' => ['foo,"=1+1",bar', "foo,\"\"'=1+1\"\",bar"],
            'NUL byte' => ["foo,\0=1+1", "foo,\0'=1+1"],
            'NUL bytes, BOM and quote' => ["foo,\0\"\0\u{FEFF}=1+1", "foo,\0\"\"\0\u{FEFF}'=1+1"],
            'full-width equals' => ['foo,＝1+1', "foo,'＝1+1"],
            'several formulas' => ['a,=1,-A1', "a,'=1,'-A1"],
            'number then expression' => ['a,-1+1', "a,'-1+1"],
            'number then other separator' => ['a;-1,cmd|x', "a;'-1,cmd|x"],
            'coordinates' => ['48.85,-2.35', '48.85,-2.35'],
            'list of numbers' => ['1,-2,+3.5,-1e5', '1,-2,+3.5,-1e5'],
            'numbers on several lines' => ["1\n-2\n-3", "1\n-2\n-3"],
            'text' => ['foo, -bar; a=b', 'foo, -bar; a=b'],
        ];
    }

    public function testLongValuesAreSanitized(): void
    {
        $digits = str_repeat('1', 2000000);
        $quotes = str_repeat('"', 2000000);
        $response = new CSVResponse([['a' => 'x,-' . $digits . '+1', 'b' => 'x,' . $quotes . '=1']]);
        $this->assertStringContainsString("x,'-1", $response->getContent());
        $this->assertStringContainsString("\"'=1", $response->getContent());

        $nulls = str_repeat("\0", 2000000);
        $response = new CSVResponse([['a' => $nulls . '=1', 'b' => 'x,' . $nulls . '=1']]);
        $this->assertStringContainsString("a;b\n'\0", $response->getContent());
        $this->assertStringContainsString("\0'=1", $response->getContent());
    }

    /**
     * @dataProvider hiddenFormulaProvider
     */
    public function testNulBytesAndFullWidthVariantsDoNotHideFormula(string $value, string $expected): void
    {
        $response = new CSVResponse([[$value => $value]]);
        $this->assertSame($expected . "\n" . $expected . "\n", $response->getContent());
    }

    public function hiddenFormulaProvider(): array
    {
        return [
            'NUL byte' => ["\0=1+1", "'\0=1+1"],
            'several NUL bytes' => ["\0\0@A1", "'\0\0@A1"],
            'NUL byte and BOM' => ["\0\u{FEFF}\0=1+1", "'\0\u{FEFF}\0=1+1"],
            'full-width equals' => ['＝1+1', "'＝1+1"],
            'full-width plus' => ['＋1+1', "'＋1+1"],
            'full-width minus' => ['－1+1', "'－1+1"],
            'full-width at' => ['＠A1', "'＠A1"],
            'NUL byte before text' => ["\0foo", "\0foo"],
            'NUL byte before number' => ["\0-5", "\0-5"],
            'full-width text' => ['Ａ＝１', 'Ａ＝１'],
        ];
    }

    public function testLeadingBomDoesNotHideFormula(): void
    {
        $bom = "\xEF\xBB\xBF";

        $response = new CSVResponse([[$bom . '=1+1' => $bom . $bom . '@A1']]);
        $this->assertSame("'" . $bom . "=1+1\n'" . $bom . $bom . "@A1\n", $response->getContent());

        $response = new CSVResponse([['a' => $bom . '=1+1']], null, ';', false, 'Y-m-d', false);
        $this->assertSame("'" . $bom . "=1+1\n", $response->getContent());

        $response = new CSVResponse([['a' => $bom . 'foo', 'b' => $bom . '-5']]);
        $this->assertSame("a;b\n" . $bom . 'foo;' . $bom . "-5\n", $response->getContent());
    }

    /**
     * @dataProvider invalidSeparatorProvider
     */
    public function testInvalidSeparatorThrows(?string $separator): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The separator must be a single character');
        new CSVResponse($this->getData(), null, $separator);
    }

    public function invalidSeparatorProvider(): array
    {
        return [[null], [''], [';;'], ['"'], ["\n"]];
    }

    public function testFileNameWindowsPathTraversal(): void
    {
        $response = new CSVResponse($this->getData(), 'C:\\Users\\..\\evil.csv');
        $this->assertEquals(
            'attachment; filename=evil.csv',
            $response->headers->get('content-disposition')
        );
    }

    public function testFileNameNonAsciiGetsAsciiFallback(): void
    {
        $response = new CSVResponse($this->getData(), 'rapport-été.csv');
        $disposition = $response->headers->get('content-disposition');
        $this->assertStringContainsString('filename=rapport-_t_.csv', $disposition);
        $this->assertStringContainsString("filename*=utf-8''rapport-%C3%A9t%C3%A9.csv", $disposition);
    }

    public function testFileNameWithPercentGetsAsciiFallback(): void
    {
        $response = new CSVResponse($this->getData(), '100%.csv');
        $disposition = $response->headers->get('content-disposition');
        $this->assertStringContainsString('filename=100_.csv', $disposition);
        $this->assertStringContainsString("filename*=utf-8''100%25.csv", $disposition);
    }

    /**
     * @dataProvider bidiFileNameProvider
     */
    public function testFileNameStripsBidiControls(string $fileName, string $expected): void
    {
        $response = new CSVResponse($this->getData(), $fileName);
        $this->assertSame('attachment; ' . $expected, $response->headers->get('content-disposition'));
    }

    public function bidiFileNameProvider(): array
    {
        $names = [
            'only bidi controls' => ["\u{202E}\u{2066}", 'filename=CSVExport.csv'],
            'before a path segment' => ["../\u{202E}../a.csv", 'filename=a.csv'],
            'rebuilt after removal' => ["a\xE2\x80\u{202E}\xAEb.csv", 'filename=ab.csv'],
            'rebuilt after control character removal' => ["a\xE2\x80\x00\xAEb.csv", 'filename=ab.csv'],
            'other characters are kept' => ["a\u{2013}b.csv", "filename=a_b.csv; filename*=utf-8''a%E2%80%93b.csv"],
        ];
        $controls = [
            0x061C, 0x200E, 0x200F, 0x202A, 0x202B, 0x202C, 0x202D, 0x202E, 0x2066, 0x2067, 0x2068, 0x2069,
        ];
        foreach ($controls as $code) {
            $names[sprintf('U+%04X', $code)] = ['a' . mb_chr($code, 'UTF-8') . 'vsc.exe', 'filename=avsc.exe'];
        }

        return $names;
    }

    public function testWriteFailureThrowsInsteadOfTruncating(): void
    {
        // sys_temp_dir can only be set at startup, hence the separate process. Above 2 MB,
        // php://temp needs a temporary file, which cannot be created here.
        $code = sprintf(
            'require %s;
            try {
                $response = new %s(array_fill(0, 3000, ["a" => str_repeat("x", 1000)]));
                echo "length: ", strlen($response->getContent());
            } catch (\RuntimeException $e) {
                echo "exception: ", $e->getMessage();
            }',
            var_export(dirname(__DIR__) . '/vendor/autoload.php', true),
            CSVResponse::class
        );
        $command = [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0'];

        $this->assertSame('length: 3003002', $this->runPhp(array_merge($command, ['-r', $code])));
        $this->assertSame(
            'exception: Unable to write the CSV data.',
            $this->runPhp(array_merge($command, ['-d', 'sys_temp_dir=' . __DIR__ . '/missing', '-r', $code]))
        );
    }

    /**
     * @param array<string> $command
     */
    private function runPhp(array $command): string
    {
        $process = proc_open($command, [1 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($process);

        return $output;
    }

    public function testNosniffHeader(): void
    {
        $response = new CSVResponse([['name' => 'Marcel']]);
        $this->assertSame('nosniff', $response->headers->get('x-content-type-options'));
    }
}
