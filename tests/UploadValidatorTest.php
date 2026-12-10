<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * The upload validator.
 *
 * The two upload endpoints used to carry their own copies of these rules and
 * had already drifted to different allowlists. They now share this one, so a
 * mistake here is a mistake in both places at once.
 */
final class UploadValidatorTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR
            . 'remoco-upload-test-' . bin2hex(random_bytes(6));
        mkdir($this->tmp);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tmp . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
            unlink($f);
        }
        @rmdir($this->tmp);
    }

    /** Build a $_FILES-shaped array around a real file holding $bytes. */
    private function candidate(string $name, string $bytes, ?int $size = null): array
    {
        $path = $this->tmp . DIRECTORY_SEPARATOR . bin2hex(random_bytes(4));
        file_put_contents($path, $bytes);

        return [
            'name'     => $name,
            'tmp_name' => $path,
            'size'     => $size ?? strlen($bytes),
            'error'    => UPLOAD_ERR_OK,
        ];
    }

    private const PNG = "\x89PNG\r\n\x1a\n" . "\x00\x00\x00\x0dIHDR";
    private const PDF = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n";

    public function testAGenuinePngIsAccepted(): void
    {
        self::assertNull(upload_validation_error($this->candidate('photo.png', self::PNG)));
    }

    public function testAGenuinePdfIsAccepted(): void
    {
        self::assertNull(upload_validation_error($this->candidate('report.pdf', self::PDF)));
    }

    public function testDisallowedExtensionIsRefused(): void
    {
        $problem = upload_validation_error($this->candidate('shell.php', '<?php echo 1;'));

        self::assertNotNull($problem);
        self::assertStringContainsString('not allowed', $problem);
    }

    public function testExtensionlessFileIsRefused(): void
    {
        self::assertNotNull(upload_validation_error($this->candidate('README', 'text')));
    }

    public function testContentsMustMatchTheExtension(): void
    {
        // A PHP script named .png — the case an extension check alone misses.
        $problem = upload_validation_error(
            $this->candidate('innocent.png', '<?php system($_GET["c"]); ?>')
        );

        self::assertNotNull($problem);
        self::assertStringContainsString('do not match', $problem);
    }

    public function testOversizeFileIsRefused(): void
    {
        $problem = upload_validation_error(
            $this->candidate('big.png', self::PNG, UPLOAD_MAX_BYTES + 1)
        );

        self::assertNotNull($problem);
        self::assertStringContainsString('too large', $problem);
    }

    public function testEmptyFileIsRefused(): void
    {
        self::assertNotNull(upload_validation_error($this->candidate('empty.png', '')));
    }

    public function testFailedUploadIsRefused(): void
    {
        $file = $this->candidate('photo.png', self::PNG);
        $file['error'] = UPLOAD_ERR_PARTIAL;

        self::assertNotNull(upload_validation_error($file));
    }

    public function testStoredNameIsRandomAndKeepsOnlyTheExtension(): void
    {
        $a = upload_stored_name('holiday photo.png');
        $b = upload_stored_name('holiday photo.png');

        self::assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $a);
        self::assertNotSame($a, $b, 'two uploads must not collide or be guessable');
        self::assertStringNotContainsString('holiday', $a);
    }

    public function testDisplayNameIsReducedToSomethingSafe(): void
    {
        self::assertSame('my_report.pdf', upload_display_name('my report.pdf'));
        self::assertSame('passwd', upload_display_name('../../etc/passwd'));
        self::assertSame('file', upload_display_name('...'));
        self::assertLessThanOrEqual(120, strlen(upload_display_name(str_repeat('a', 500) . '.pdf')));
    }

    /** @dataProvider hostileStoredNames */
    public function testUploadPathRejectsAnythingWeDidNotWrite(string $name): void
    {
        // file_path comes back out of the database, so download.php must not
        // be talked into reading outside the storage directory.
        self::assertNull(upload_path($name));
    }

    public static function hostileStoredNames(): array
    {
        return [
            'traversal'      => ['../../includes/api_config.php'],
            'absolute'       => ['/etc/passwd'],
            'windows path'   => ['C:\\xampp\\php\\php.ini'],
            'null byte'      => ["abcdef0123456789abcdef0123456789.png\0.php"],
            'wrong shape'    => ['photo.png'],
            'too short'      => ['abc.png'],
            'no extension'   => [str_repeat('a', 32)],
            'empty'          => [''],
        ];
    }

    public function testUploadPathAcceptsANameWeWrote(): void
    {
        $name = upload_stored_name('photo.png');

        self::assertNotNull(upload_path($name));
        self::assertStringEndsWith($name, (string) upload_path($name));
    }

    public function testStorageIsOutsideTheWebRoot(): void
    {
        // The whole point of the move: a stored file must not be reachable by
        // URL, only through download.php after a membership check.
        $dir = str_replace('\\', '/', upload_storage_dir());

        self::assertStringNotContainsString('/public/', $dir . '/');
    }
}
