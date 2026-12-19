<?php

declare(strict_types=1);

namespace Drupal\site_template_helper;

use Composer\Composer;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\Installer\PackageEvent;
use Composer\Installer\PackageEvents;
use Composer\IO\IOInterface;
use Composer\Json\JsonFile;
use Composer\Plugin\PluginInterface;

/**
 * Provides functionality to set up and scaffold Drupal site templates.
 */
final readonly class Plugin implements PluginInterface, EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      PackageEvents::PRE_PACKAGE_INSTALL => 'onPreInstall',
      PackageEvents::POST_PACKAGE_INSTALL => 'onPostInstall',
    ];
  }

  /**
   * Reacts when a package is installed.
   *
   * @param \Composer\Installer\PackageEvent $event
   *   The event being handled.
   */
  public function onPreInstall(PackageEvent $event): void {
    $package = $event->getOperation()->getPackage();
    $extra = $package->getExtra();

    // If this is a recipe with files to scaffold, allow it to do that.
    if ($package->getType() === 'drupal-recipe' && isset($extra['drupal-scaffold']['file-mapping'])) {
      $composer = $event->getComposer();

      $file = new JsonFile($composer->getConfig()->getConfigSource()->getName());
      $data = $file->read();

      $data['extra']['drupal-scaffold']['allowed-packages'] = array_unique([
        ...($data['extra']['drupal-scaffold']['allowed-packages'] ?? []),
        $package->getName(),
      ]);
      $file->write($data);

      // Also update the root package in memory, so other plugins will be aware
      // of what we changed.
      $composer->getPackage()->setExtra($data['extra']);
    }
  }

  /**
   * Reacts after a recipe is installed.
   *
   * @param \Composer\Installer\PackageEvent $event
   *   The event being handled.
   *
   * @todo Remove when https://www.drupal.org/node/3607162 is released and this
   *   plugin conflicts with core <12.1.
   */
  public function onPostInstall(PackageEvent $event): void {
    $package = $event->getOperation()->getPackage();

    if ($package->getType() === 'drupal-recipe') {
      $project_root = dirname(
        $event->getComposer()->getConfig()->getConfigSource()->getName(),
      );
      assert(is_dir($project_root) && is_writable($project_root));

      $file = new JsonFile($project_root . '/recipe-unpack.json');
      $list = $file->exists() ? $file->read() : [];
      $name = $package->getName();
      $list[$name] = $package->getPrettyVersion();
      $file->write($list);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function activate(Composer $composer, IOInterface $io): void {
    // Nothing to do here.
  }

  /**
   * {@inheritdoc}
   */
  public function deactivate(Composer $composer, IOInterface $io): void {
    // Nothing to do here.
  }

  /**
   * {@inheritdoc}
   */
  public function uninstall(Composer $composer, IOInterface $io): void {
    // Nothing to do here.
  }

}
