# Views Ajax History

## CONTENTS OF THIS FILE

- Introduction
- Requirements
- Installation
- Configuration
- Uninstalling
- Maintainers


## Introduction

Supports bookmarking of AJAX views, including exposed filters and pagination.
On Drupal 11.3+ core does this too; on earlier versions this module provides
it.

Compared to Drupal core (11.3+):

1. It is enabled per view, rather than for all AJAX views.
1. Query arguments can be excluded from the URL (for example when used with
   Views Reference Field).
1. Each change is added to the browser history, so the back button returns to
   the previous filters and page. Core only updates the current URL.

When enabled on a view, core's own URL updating is turned off for that view.


## Requirements

- Drupal 10.1 or later
- Views (Drupal core)


## Installation

Install as you would normally install a contributed Drupal module, for example
with `composer require drupal/views_ajax_history`. For further information, see
[Installing Drupal Modules](https://www.drupal.org/docs/extending-drupal/installing-drupal-modules).


## Configuration

1. Edit the View.
1. Open Advanced → Other → Use AJAX.
1. Tick "Use AJAX" (Drupal core).
1. Then tick "Record interactions into AJAX history" (this module).
1. Optionally, list query arguments to leave out of the URL under "Exclude
   query arguments from the URL", one per line. Any argument starting with a
   listed name is excluded.
1. Save the View.


## Uninstalling

If core's behavior is enough for you on Drupal 11.3+, you can uninstall this
module; its settings are removed from your views on uninstall.


## Maintainers

- Théodore Biadala - [nod_](https://www.drupal.org/u/nod_)
- Andrei Mateescu - [amateescu](https://www.drupal.org/u/amateescu)
- Joël Pittet - [joelpittet](https://www.drupal.org/u/joelpittet)
- Kálmán Hosszu - [kalman.hosszu](https://www.drupal.org/u/kalmanhosszu)
- Ivan Trokhanenko - [i-trokhanenko](https://www.drupal.org/u/i-trokhanenko)
- Scott Euser - [scott_euser](https://www.drupal.org/u/scott_euser)
