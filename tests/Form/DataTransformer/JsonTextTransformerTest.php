<?php

namespace Ferkert\Tests\Form\DataTransformer;

use Ferkert\Form\DataTransformer\JsonTextTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Exception\TransformationFailedException;

class JsonTextTransformerTest extends TestCase
{
    public function testTransformEmptyValueIsEmptyText(): void
    {
        $this->assertSame('', new JsonTextTransformer()->transform(null));
        $this->assertSame('', new JsonTextTransformer()->transform([]));
    }

    public function testTransformIsPrettyPrinted(): void
    {
        $this->assertSame(
            "{\n    \"secure-http\": false\n}",
            new JsonTextTransformer()->transform(['secure-http' => false]),
        );
    }

    public function testTransformFailsForValueWithoutJson(): void
    {
        $this->expectException(TransformationFailedException::class);
        $this->expectExceptionMessage('Malformed UTF-8 characters');

        new JsonTextTransformer()->transform(['name' => "\xB1\x31"]);
    }

    #[DataProvider('emptyTexts')]
    public function testReverseTransformEmptyTextIsNull(string $text): void
    {
        $this->assertNull(new JsonTextTransformer()->reverseTransform($text));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function emptyTexts(): array
    {
        return [
            'empty' => [''],
            'whitespace' => [" \n"],
            'empty object' => ['{}'],
            'empty array' => ['[]'],
        ];
    }

    public function testReverseTransformDecodesObjectsAsArrays(): void
    {
        $this->assertSame(
            ['secure-http' => false],
            new JsonTextTransformer()->reverseTransform(' {"secure-http": false} '),
        );
    }

    public function testReverseTransformFailsForInvalidJson(): void
    {
        $this->expectException(TransformationFailedException::class);
        $this->expectExceptionMessage('Syntax error');

        new JsonTextTransformer()->reverseTransform('{"secure-http": }');
    }
}
