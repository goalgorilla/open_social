<?php

declare(strict_types=1);

namespace Drupal\social\Behat\Chrome;

use DMore\ChromeDriver\ChromeDriver as ChromeDriverBase;

/**
 * Contains Open Social specific modifications to the Chrome Driver.
 *
 * It used to wait for CKEditor 4 instances to be ready after every page visit.
 * CKEditor 4 is gone, so it has no modifications for now. The class stays so
 * that behat.yml files that load \Drupal\social\Behat\Chrome\ChromeExtension
 * keep working.
 */
class ChromeDriver extends ChromeDriverBase {

}
