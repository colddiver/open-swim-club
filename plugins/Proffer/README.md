# CakePHP4-Proffer
An upload plugin for CakePHP 4.

## This copy (Open Swim Club)

Vendored from davidyell/proffer and patched here; it is ours to fix (CONTRIBUTING.md), and the upstream
docs below describe the original. What differs:

- **The folder and the filename are never taken from request data.** `beforeMarshal` drops the
  `dir` field and any non-upload value of the upload field; a seed is used only if it is a plain
  name (`ProfferPath::isSafeSegment()`), and deletes are confined to a seed folder of their own table
  and field. A posted `photo_dir` of `../../evil` once wrote a member's PHP file under webroot.
- **`accept`** (callable, path → extension or null): decides from the bytes what an upload is, and
  stores it as `<uuid>.<extension>`. Open Swim Club passes `App\Service\ServableImage::extensionOfFile`.
- **`stripMetadata`** (bool): rewrites the original without EXIF, turned the way the camera said.
- **`maxPixels`** (int, default 40,000,000): past it an image keeps its original and gets no
  thumbnails, because decoding it would be a fatal out-of-memory error.
- The commands run again (`proffer cleanup <Table> --dry-run`, `proffer generate <Table>`), from
  the configured `root`, and one unreadable image costs only itself.
- The host uses two classes besides the behaviour: `Proffer\Lib\ImageTransform` and
  `Proffer\Lib\ProfferPath`. Nothing here uses the host.
- Tests live in the host: `tests/TestCase/Plugin/UploadPathConfinementTest.php`.

![Proffer definition](http://i.imgur.com/OaAqQ6x.png)

## What is it?
This plugin allows images and files to be uploaded, and includes a bundled image library for generating thumbnails from source images. You can also 
rename images.

## Requirements
* PHP 7.2+
* Database
* CakePHP 4
* [Composer](http://getcomposer.org/)
* [File Info is enabled](http://php.net/manual/en/book.fileinfo.php) for mimetype validation

For more requirements, please check the `composer.json` file in the repository.

This plugin implements the [Intervention](http://image.intervention.io/) image library.

## Status
[![Build Status](https://travis-ci.org/davidyell/CakePHP-Proffer.svg?branch=master)](https://travis-ci.org/davidyell/CakePHP-Proffer)
[![Coverage Status](https://coveralls.io/repos/davidyell/CakePHP3-Proffer/badge.png)](https://coveralls.io/r/davidyell/CakePHP3-Proffer)
[![Dependency Status](https://www.versioneye.com/user/projects/54eee43931e55e12f9000018/badge.svg?style=flat)](https://www.versioneye.com/user/projects/54eee43931e55e12f9000018)
[![Latest Stable Version](https://poser.pugx.org/davidyell/proffer/v/stable.svg)](https://packagist.org/packages/davidyell/proffer) [![Total Downloads](https://poser.pugx.org/davidyell/proffer/downloads.svg)](https://packagist.org/packages/davidyell/proffer) [![Latest Unstable Version](https://poser.pugx.org/davidyell/proffer/v/unstable.svg)](https://packagist.org/packages/davidyell/proffer) [![License](https://poser.pugx.org/davidyell/proffer/license.svg)](https://packagist.org/packages/davidyell/proffer)
[![SensioLabsInsight](https://insight.sensiolabs.com/projects/65daa950-3128-44ef-b388-d4370efd853c/mini.png)](https://insight.sensiolabs.com/projects/65daa950-3128-44ef-b388-d4370efd853c)

## Documentation
All the documentation can be found in the [docs](docs) folder.
* [Installation](docs/installation.md)
* [Configuration](docs/configuration.md)
* [Validation](docs/validation.md)
* [Customisation](docs/customisation.md)
* [Shell tasks](docs/shell.md)
* [Examples](docs/examples.md)
* [FAQ](docs/faq.md)
* [Upgrading](docs/upgrading.md)

## Contribution
Please open a pull request or submit an issue if there is anything you would like to contribute. Please write a test for
any new functionality that you add and be sure to run the tests before you commit. Also don't forget to run PHPCS with
the PSR2 standard to avoid errors in TravisCI.

:warning: Please target CakePHP 4 related PRs to the `cake-4` branch and other PRs at the `develop` branch.

## License
Please see [LICENSE](LICENSE)
