<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\ServiceRequest;
use App\Enum\RequestType;
use App\Upload\RequestImageStorage;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\All;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Image;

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
            ->add('images', FileType::class, [
                // Not mapped: the workflow names and stores the files (ADR-018).
                'mapped' => false,
                'required' => false,
                'multiple' => true,
                'label' => 'request.images',
                'help' => 'request.images_help',
                'attr' => ['accept' => implode(',', array_keys(RequestImageStorage::EXTENSIONS))],
                'constraints' => [
                    new Count(max: RequestImageStorage::MAX_IMAGES, maxMessage: 'validation.images_count'),
                    new All([
                        new Image(
                            maxSize: RequestImageStorage::MAX_SIZE,
                            mimeTypes: array_keys(RequestImageStorage::EXTENSIONS),
                            mimeTypesMessage: 'validation.image_type',
                            maxSizeMessage: 'validation.image_size',
                            uploadErrorMessage: 'validation.image_upload',
                            uploadIniSizeErrorMessage: 'validation.image_size',
                            uploadFormSizeErrorMessage: 'validation.image_size',
                        ),
                    ]),
                ],
            ])
            ->add('contactForm', ContactFormType::class, ['label' => false]);

        if ($options['honeypot']) {
            $builder->add(HoneypotType::FIELD_NAME, HoneypotType::class);
        }
    }

    /**
     * The uploaded photos of a submitted, valid form.
     *
     * @param FormInterface<ServiceRequest> $form
     *
     * @return list<UploadedFile>
     */
    public static function images(FormInterface $form): array
    {
        $data = $form->get('images')->getData();

        return \is_array($data) ? array_values(array_filter($data, static fn (mixed $file): bool => $file instanceof UploadedFile)) : [];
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
