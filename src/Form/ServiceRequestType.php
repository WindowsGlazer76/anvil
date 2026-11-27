<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\ServiceRequest;
use App\Enum\RequestType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Repair or maintenance request with embedded contact form (Changes §8 A).
 * Used by customers and, with the same fields, by the "+" button in the admin area.
 *
 * @extends AbstractType<ServiceRequest>
 */
final class ServiceRequestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var RequestType $type */
        $type = $options['request_type'];

        $builder
            ->add('device', TextType::class, [
                'label' => 'request.device',
                'attr' => ['maxlength' => 50, 'placeholder' => 'request.device_placeholder'],
            ])
            ->add('description', TextareaType::class, [
                'label' => RequestType::Repair === $type ? 'request.description_repair' : 'request.description_maintenance',
                'attr' => ['maxlength' => 1000, 'rows' => 6],
            ])
            ->add('contactForm', ContactFormType::class, ['label' => false]);

        if ($options['honeypot']) {
            $builder->add(HoneypotType::FIELD_NAME, HoneypotType::class);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ServiceRequest::class,
            'honeypot' => true,
        ]);
        $resolver->setRequired('request_type');
        $resolver->setAllowedTypes('request_type', RequestType::class);
        $resolver->setAllowedTypes('honeypot', 'bool');
    }
}
