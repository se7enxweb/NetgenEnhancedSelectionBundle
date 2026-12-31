Netgen Enhanced Selection Bundle installation instructions
==========================================================

Requirements
------------

* Ibexa Platform 4.0+

Installation steps
------------------

### Use Composer

Run the following command from your project root to install the bundle:

```bash
$ composer require netgen/enhanced-selection-bundle
```

### Activate the bundle

Activate the bundle in `config/bundles.php` file.

```php
<?php

return [
    ...,

    Netgen\Bundle\EnhancedSelectionBundle\NetgenEnhancedSelectionBundle::class => ['all' => true],

    ...
];
```

### Create the database table

A new project gets the table `sckenhancedselection` from `exponential:install`. A project that is installed already, and
gets the bundle later or did not have the table so far, creates it with its next migrations:

```bash
php bin/console ibexa:doctrine:migrations:migrate
```

A table that exists stays as it is.

### Clear the caches

Clear Ibexa Platform caches.

```bash
php bin/console cache:clear
```

### Use the bundle

You can now load and create content with `sckenhancedselection` field type.
