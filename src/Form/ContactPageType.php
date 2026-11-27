<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\ContactForm;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Standalone contact form on /kontakt: the message is required (Changes §5).
 *
 * @extends AbstractType<ContactForm>
 */
final class ContactPageType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add(HoneypotType::FIELD_NAME, HoneypotType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'message_required' => true,
            'validation_groups' => ['Default', ContactForm::GROUP_CONTACT_PAGE],
        ]);
    }

    public function getParent(): string
    {
        return ContactFormType::class;
    }
}
