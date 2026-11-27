<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\ContactForm;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Contact data, used standalone on /kontakt and embedded in the request forms.
 *
 * @extends AbstractType<ContactForm>
 */
final class ContactFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, ['label' => 'contact.first_name', 'attr' => ['maxlength' => 100, 'autocomplete' => 'given-name']])
            ->add('lastName', TextType::class, ['label' => 'contact.last_name', 'attr' => ['maxlength' => 100, 'autocomplete' => 'family-name']])
            ->add('street', TextType::class, ['label' => 'contact.street', 'attr' => ['maxlength' => 150, 'autocomplete' => 'street-address']])
            ->add('postalCode', TextType::class, ['label' => 'contact.postal_code', 'attr' => ['maxlength' => 10, 'autocomplete' => 'postal-code']])
            ->add('city', TextType::class, ['label' => 'contact.city', 'attr' => ['maxlength' => 100, 'autocomplete' => 'address-level2']])
            // Free text, no dropdown (Changes §5).
            ->add('country', TextType::class, ['label' => 'contact.country', 'attr' => ['maxlength' => 50, 'autocomplete' => 'country-name']])
            ->add('mobilePhone', TelType::class, ['label' => 'contact.mobile_phone', 'attr' => ['maxlength' => 25, 'autocomplete' => 'tel']])
            ->add('privatePhone', TelType::class, ['label' => 'contact.private_phone', 'required' => false, 'attr' => ['maxlength' => 25]])
            ->add('email', EmailType::class, ['label' => 'contact.email', 'attr' => ['maxlength' => 254, 'autocomplete' => 'email']])
            ->add('message', TextareaType::class, [
                'label' => $options['message_required'] ? 'contact.message' : 'contact.message_optional',
                'required' => $options['message_required'],
                'attr' => ['maxlength' => 1000, 'rows' => 5],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ContactForm::class,
            'message_required' => false,
        ]);
        $resolver->setAllowedTypes('message_required', 'bool');
    }
}
