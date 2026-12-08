<?php
namespace Xamplifier\Etl\Test\Extractor;

use PHPUnit\Framework\TestCase;
use Xamplifier\Etl\Extractor\Csv;

class CsvTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'etl-csv-');
        file_put_contents(
            $this->file,
            "email,name,username\nsynthetic@example.test,Synthetic User,synthetic\n"
        );
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function test_get_headers()
    {
        $extractor = new Csv($this->file);
        $actual = $extractor->getHeaders();
        $expected = ['email', 'name', 'username'];

        $this->assertEquals($expected, $actual);
    }

    public function test_get_rows_preserves_associative_csv_output()
    {
        $extractor = new Csv($this->file);

        $this->assertSame([
            1 => [
                'email' => 'synthetic@example.test',
                'name' => 'Synthetic User',
                'username' => 'synthetic',
            ],
        ], $extractor->getRows());
    }
}
