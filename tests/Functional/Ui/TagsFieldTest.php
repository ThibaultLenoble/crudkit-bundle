<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Ui;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Twig\Environment;

final class TagsFieldTest extends WebTestCase
{
    private const array COLOURS = ['Red' => 'red', 'Green' => 'green', 'Blue' => 'blue'];

    public function testASelectWithSeveralChoicesIsMarkedForTags(): void
    {
        $select = $this->render(['multiple' => true], ['red', 'blue'])->filter('select[name="item[colours][]"]');

        self::assertSame('', $select->attr('data-core-tags'));
        self::assertNotNull($select->attr('multiple'));
        self::assertSame('Add…', $select->attr('data-placeholder'));
        self::assertSame('Remove %label%', $select->attr('data-remove'));
        // The choices stay in the select, which is the value sent with the form
        self::assertSame(['red', 'blue'], $select->filter('option[selected]')->each(static fn (Crawler $option): string => (string) $option->attr('value')));
    }

    public function testTheAttributesOfTheFieldWin(): void
    {
        $select = $this->render(['multiple' => true, 'attr' => ['data-placeholder' => 'Find a colour…']])->filter('select');

        self::assertSame('Find a colour…', $select->attr('data-placeholder'));
        self::assertSame('', $select->attr('data-core-tags'));
    }

    public function testTagsCanBeTurnedOffForAField(): void
    {
        $select = $this->render(['multiple' => true, 'attr' => ['data-core-tags' => false]])->filter('select');

        self::assertNotNull($select->attr('multiple'));
        self::assertNull($select->attr('data-core-tags'));
    }

    public function testOtherChoiceFieldsAreLeftAlone(): void
    {
        self::assertCount(0, $this->render([])->filter('[data-core-tags]'));
        self::assertCount(0, $this->render(['multiple' => true, 'expanded' => true])->filter('[data-core-tags]'));
    }

    public function testTheScriptIsLoaded(): void
    {
        $client = self::createClient();

        $crawler = $client->request('GET', '/admin/login');

        // AssetMapper adds a hash of the content to the name
        self::assertCount(1, $crawler->filter('script[type="module"][src^="/assets/crud_kit/scripts/tags-"]'));
    }

    /**
     * @param array<string, mixed> $options options of the choice field
     * @param list<string>|null    $data
     */
    private function render(array $options, ?array $data = null): Crawler
    {
        $factory = self::getContainer()->get('form.factory');
        self::assertInstanceOf(FormFactoryInterface::class, $factory);
        $form = $factory->createNamedBuilder('item', FormType::class, ['colours' => $data], ['csrf_protection' => false])
            ->add('colours', ChoiceType::class, ['choices' => self::COLOURS, 'required' => false] + $options)
            ->getForm();
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return new Crawler($twig->createTemplate('{{ form(form) }}')->render(['form' => $form->createView()]));
    }
}
