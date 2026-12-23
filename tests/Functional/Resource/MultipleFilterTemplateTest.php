<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Resource;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;

/**
 * The control of an association filter: one item, or several as tags (#[Filter(multiple: true)]).
 */
final class MultipleFilterTemplateTest extends KernelTestCase
{
    private const string URL = '/admin/autocomplete/product/category';

    public function testSeveralItemsAreSearchedOnTheServer(): void
    {
        $select = $this->render(multiple: true, complete: false)->filter('select');

        self::assertNotNull($select->attr('multiple'));
        self::assertSame('', $select->attr('data-core-tags'));
        self::assertSame(self::URL, $select->attr('data-source'));
        // Not the single autocomplete, which keeps one value
        self::assertNull($select->attr('data-core-autocomplete'));
        self::assertCount(0, $select->filter('option[value=""]'));
        self::assertSame(['a'], $select->filter('option[selected]')->each(static fn (Crawler $option): string => (string) $option->attr('value')));
    }

    public function testEveryItemInThePageNeedsNoServer(): void
    {
        self::assertNull($this->render(multiple: true, complete: true)->filter('select')->attr('data-source'));
    }

    public function testOneItemKeepsTheAutocomplete(): void
    {
        $select = $this->render(multiple: false, complete: false)->filter('select');

        self::assertNull($select->attr('multiple'));
        self::assertSame(self::URL, $select->attr('data-core-autocomplete'));
        self::assertCount(1, $select->filter('option[value=""]'));
    }

    private function render(bool $multiple, bool $complete): Crawler
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return new Crawler($twig->render('@CrudKit/filter/entity.html.twig', [
            'mode' => 'field',
            'id' => 'core-filter-category',
            'name' => 'f[category]',
            'label' => 'Category',
            'autocomplete' => self::URL,
            'multiple' => $multiple,
            'view' => ['choices' => ['a' => 'Garden', 'b' => 'Office'], 'selected' => ['a'], 'complete' => $complete],
        ]));
    }
}
