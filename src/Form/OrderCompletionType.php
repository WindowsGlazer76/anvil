<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Data\OrderCompletionData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Input for "Auftragsabschluss" (Changes §8 C).
 *
 * @extends AbstractType<OrderCompletionData>
 */
final class OrderCompletionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('finalPrice', NumberType::class, [
                'label' => 'completion.final_price',
                'input' => 'string',
                'scale' => 2,
                'html5' => true,
                'attr' => ['min' => 0, 'step' => '0.01', 'inputmode' => 'decimal'],
            ])
            ->add('returnTrackingNumber', TextType::class, ['label' => 'completion.return_tracking_number', 'attr' => ['maxlength' => 40]])
            ->add('returnLabelInvoiceNumber', TextType::class, ['label' => 'completion.return_label_invoice_number', 'attr' => ['maxlength' => 25]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => OrderCompletionData::class]);
    }
}
