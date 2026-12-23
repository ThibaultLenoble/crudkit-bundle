# Symfony Flex recipe

The recipe of `crudkit/crudkit-bundle`, in the layout of [symfony/recipes-contrib](https://github.com/symfony/recipes-contrib), to submit there once the package is on Packagist. It registers the bundle and copies its configuration, its routes and a user entity. The security configuration stays manual (see the main README): a recipe does not change an existing file.

The demo application starts from the same files (`demo/config/packages/crud_kit.yaml`, `demo/config/routes/crud_kit.yaml`, `demo/src/Entity/User.php`), with its own brand and options.
