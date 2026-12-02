<?php

namespace App\Scramble;

use Dedoc\Scramble\Extensions\OperationExtension;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;

class AddGlobalHeadersExtension extends OperationExtension
{
    /**
     * Attach global Accept-Language and Accept headers to documented operations.
     */
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        /** @var list<string> $supportedLocales */
        $supportedLocales = config('app.supported_locales', ['en', 'ar']);
        $defaultLocale = (string) config('app.locale', $supportedLocales[0] ?? 'en');

        $operation->addParameters([
            Parameter::make('Accept-Language', 'header')
                ->description('Select the language for the response.')
                ->setSchema(Schema::fromType(
                    (new StringType)
                        ->enum($supportedLocales)
                        ->default($defaultLocale)
                ))
                ->example($defaultLocale),

            Parameter::make('Accept', 'header')
                ->description('Specifies the media type of the response.')
                ->setSchema(Schema::fromType(new StringType))
                ->example('application/json'),
        ]);
    }
}
