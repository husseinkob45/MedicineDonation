# MedicineDonation

A PHP and MySQL senior project connecting medicine donors with recipients. The application includes medicine listings, donation requests, and administrator tools.

## Local configuration

Configure `MEDICINE_DB_HOST`, `MEDICINE_DB_USER`, `MEDICINE_DB_PASSWORD`, and `MEDICINE_DB_NAME` for your local database. The PHP runtime needs mysqli. Install the dependencies listed in composer.json with `composer install`.

To provision an administrator for an initialized database, set `MEDICINE_ADMIN_USERNAME`, `MEDICINE_ADMIN_EMAIL`, `MEDICINE_ADMIN_PASSWORD`, and `MEDICINE_ADMIN_PHONE` in a local shell and run `php methods/add-admin.php`. Clear those administrator settings afterward.
