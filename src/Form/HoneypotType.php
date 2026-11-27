<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Hidden field that people never see and bots tend to fill in (ADR-007).
 * It is hidden with CSS, not with type="hidden", so simple bots still fill it.
 *
 * @extends AbstractType<string|null>
 */
final class HoneypotType extends AbstractType
{
    public const FIELD_NAME = 'website';

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'mapped' => false,
            'required' => false,
            'label' => 'honeypot.label',
            'constraints' => [new Assert\Blank(message: 'validation.honeypot')],
            'attr' => ['tabindex' => '-1', 'autocomplete' => 'off'],
            'row_attr' => ['class' => 'hp-field', 'aria-hidden' => 'true'],
        ]);
    }

    public function getParent(): string
    {
        return TextType::class;
    }
}
