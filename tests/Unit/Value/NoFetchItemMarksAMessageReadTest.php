<?php

declare(strict_types=1);

namespace CoolMS\Imap\Tests\Unit\Value;

use CoolMS\Imap\Value\FetchItem;
use CoolMS\Imap\Value\Section;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

use function preg_match;
use function str_starts_with;

/**
 * Reading a message never marks it read. A fetch of BODY[...], BINARY[...], RFC822 or RFC822.TEXT sets \Seen as a
 * side effect (RFC 9051 s.6.4.5); their PEEK forms do not. RFC822.HEADER does not set it either, and is refused too,
 * to be safe. Every item this package can ask for is walked -- each
 * constructor, and the body item for every kind of section -- so an item added later that reads a body without
 * peeking fails here.
 */
final class NoFetchItemMarksAMessageReadTest extends TestCase
{
    /** The items whose fetch sets \Seen. */
    private const string MARKS_READ = '/^(BODY\[|BINARY\[|RFC822$|RFC822\.TEXT$|RFC822\.HEADER$)/';

    #[Test]
    public function noItemAReadAsksForMarksTheMessageRead(): void
    {
        $walked = 0;
        foreach ($this->items() as $name => $item) {
            self::assertSame(0, preg_match(self::MARKS_READ, $item->wire), $name . ' asks for ' . $item->wire);
            ++$walked;
        }
        // The walk sees every constructor and the body item of each section kind, or it proves nothing.
        self::assertGreaterThanOrEqual(15, $walked, 'items walked');
    }

    #[Test]
    public function everyBodyItemPeeks(): void
    {
        foreach ($this->items() as $name => $item) {
            if ('body' === $name || str_starts_with($name, 'body(')) {
                self::assertStringStartsWith('BODY.PEEK[', $item->wire, $name);
            }
        }
    }

    /** @return iterable<string, FetchItem> */
    private function items(): iterable
    {
        foreach (new ReflectionClass(FetchItem::class)->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isStatic() && 0 === $method->getNumberOfRequiredParameters()) {
                $item = $method->invoke(null);
                self::assertInstanceOf(FetchItem::class, $item);
                yield $method->getName() => $item;
            }
        }
        yield 'body(text)' => FetchItem::body(Section::text());
        yield 'body(header)' => FetchItem::body(Section::header());
        yield 'body(part 1)' => FetchItem::body(Section::part(1));
        yield 'body(part 1, partial)' => FetchItem::body(Section::part(1), 0, 100);
        yield 'body(header fields)' => FetchItem::body(Section::headerFields('from', 'subject'));
    }
}
