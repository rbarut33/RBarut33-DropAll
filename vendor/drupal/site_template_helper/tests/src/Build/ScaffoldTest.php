<?php

declare(strict_types=1);

namespace Drupal\Tests\site_template_helper\Build;

use Composer\InstalledVersions;
use Composer\Json\JsonFile;
use Drupal\BuildTests\Framework\BuildTestBase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests interaction with the scaffold plugin.
 */
#[Group('site_template_helper')]
final class ScaffoldTest extends BuildTestBase {

  /**
   * Tests that recipes are automatically added to the scaffold allow-list.
   */
  public function testScaffoldAllowedOnInstall(): void {
    $workspace = $this->getWorkspaceDirectory();

    // Copy the fixture to the workspace.
    (new Filesystem())->mirror(dirname(__DIR__, 2) . '/fixture', $workspace);

    $plugin = InstalledVersions::getInstallPath('drupal/core-composer-scaffold');
    $this->executeCommand("composer repository add scaffold path $plugin");
    $this->assertCommandSuccessful();

    // Make sure the plugin can be loaded.
    $this->executeCommand('composer repository add plugin path ' . dirname(__DIR__, 3));
    $this->assertCommandSuccessful();

    $this->executeCommand('composer install');
    $this->assertCommandSuccessful();

    $this->executeCommand('composer require drupal/scaffold_b');
    $this->assertCommandSuccessful();

    $file = new JsonFile($workspace . '/composer.json');
    $data = $file->read();
    $this->assertIsArray($data);
    $allowed = $data['extra']['drupal-scaffold']['allowed-packages'];
    sort($allowed);
    $this->assertSame(['drupal/scaffold_a', 'drupal/scaffold_b'], $allowed);
    $this->assertFileExists($workspace . '/a.txt');
    $this->assertFileExists($workspace . '/b.txt');
    $this->assertLockFileIsValid();

    // If we reinstall one of the packages, it should not be duplicated in
    // the allow list.
    $this->executeCommand('composer reinstall drupal/scaffold_a');
    $this->assertCommandSuccessful();
    $data = $file->read();
    $this->assertIsArray($data);
    $this->assertCount(2, $data['extra']['drupal-scaffold']['allowed-packages']);
    $this->assertLockFileIsValid();

    // We should have written the recipe versions to a file.
    $file = new JsonFile($workspace . '/recipe-unpack.json');
    $this->assertTrue($file->exists());
    $data = $file->read();
    $this->assertIsArray($data);
    $this->assertCount(2, $data);
    $this->assertSame('1.0.0', $data['drupal/scaffold_a']);
    $this->assertSame('1.1.0', $data['drupal/scaffold_b']);
  }

  /**
   * Asserts that the workspace's composer.json and composer.lock are valid.
   */
  private function assertLockFileIsValid(): void {
    $this->executeCommand('composer validate --strict --check-lock --no-check-all');
    $this->assertCommandSuccessful();
  }

}
