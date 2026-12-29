<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\Form;

use CrudKit\Bundle\Form\Resource\AutocompleteType;
use CrudKit\Bundle\Tests\App\Entity\Document;
use CrudKit\Bundle\Tests\App\Entity\Folder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<Document>
 */
final class DocumentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, ['empty_data' => ''])
            ->add('folder', AutocompleteType::class, ['required' => false])
            ->add('copy', EntityType::class, ['class' => Folder::class, 'choice_label' => 'title', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Document::class]);
    }
}
