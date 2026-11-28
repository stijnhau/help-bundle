<?php

declare(strict_types=1);

namespace Stijnhau\HelpBundle\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** A help section. The rules are HelpAdmin's, not the form's. */
final class HelpSectionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, ['label' => 'form.title', 'attr' => ['maxlength' => 200]])
            ->add('slug', TextType::class, ['label' => 'form.slug', 'help' => 'form.slug_help', 'attr' => ['maxlength' => 60, 'pattern' => '[a-z0-9]+(-[a-z0-9]+)*']])
            ->add('icon', TextType::class, ['label' => 'form.icon', 'help' => 'form.icon_help', 'attr' => ['maxlength' => 16]])
            ->add('position', IntegerType::class, ['label' => 'form.position', 'help' => 'form.position_help'])
            ->add('faq', CheckboxType::class, ['label' => 'form.faq', 'help' => 'form.faq_help'])
            ->add('body', TextareaType::class, ['label' => 'form.body', 'attr' => ['rows' => 12, 'data-help-editor' => '']]);

        if ([] !== $options['locales']) {
            $translations = $builder->create('translations', FormType::class, ['label' => 'form.translations', 'help' => 'form.translations_help']);
            foreach ($options['locales'] as $locale) {
                $translations->add($locale, FormType::class, ['label' => strtoupper($locale)])
                    ->get($locale)
                    ->add('title', TextType::class, ['label' => 'form.title', 'attr' => ['maxlength' => 200, 'lang' => $locale]])
                    ->add('body', TextareaType::class, ['label' => 'form.body', 'attr' => ['rows' => 8, 'lang' => $locale, 'data-help-editor' => '']]);
            }
            $builder->add($translations);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['locales' => [], 'translation_domain' => 'stijnhau_help', 'required' => false]);
        $resolver->setAllowedTypes('locales', 'array');
    }
}
