<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Data\OrderCreationData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Input for "Auftrag erstellen" (Changes §8 B).
 *
 * @extends AbstractType<OrderCreationData>
 */
final class OrderCreationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('estimatedPrice', NumberType::class, [
                'label' => 'order.estimated_price',
                'input' => 'string',
                'scale' => 2,
                'html5' => true,
                'attr' => ['min' => 0, 'step' => '0.01', 'inputmode' => 'decimal'],
            ])
            ->add('inboundTrackingNumber', TextType::class, ['label' => 'order.inbound_tracking_number', 'attr' => ['maxlength' => 40]])
            ->add('inboundLabelInvoiceNumber', TextType::class, ['label' => 'order.inbound_label_invoice_number', 'attr' => ['maxlength' => 25]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => OrderCreationData::class]);
    }
}
