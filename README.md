# LHXC Show Submissions

This Wordpress plugin allows users to submit their shows & flyers on the Louisville Hardcore Show Submissions page for use with The Events Calendar plugin.

## Features

- Submit shows with a title, date, and flyer attachment
- Submissions are reviewed by an admin before being added to the Flyer Archive or Shows Calendar. Approvals and additions can be done separately
- Once approved, the show is added to The Events Calendar automatically. Refinement can be done before publishing the new post
- Options are available to dispatch email notifications upon either submission or approval. At current, only a hardcoded list of emails will be used. Future versions may use the submitter's info or the promoters.
- Filter the submissions list by status and inclusive submitted-date range, and update selected submissions' statuses in bulk. Bulk approval follows the same event creation and notification workflow as individual approval.

## Installation
Build the plugin with `npm run build`, then include the generated `dist/` directory when packaging or deploying it to `wp-content/plugins`. The checkout does not track built assets.
Form and admin asset URLs are versioned using the built file contents. After deploying, clear any page cache that may still serve older asset URLs.

WordPress 7.2 is the compatibility target. The Events Calendar must be active to approve submissions. Approval creates a published event; unapproving a submission does not remove or unpublish an existing event. Reapproval reuses events created by this version. Events created by older versions are not linked to their submissions and should be checked for duplicates before reapproval.

## To Build
Run `npm run build` to build the plugin.

## To Test
Run `npm run cypress:open` to open the Cypress test runner.
Run `npm run test:e2e` to run headless Cypress tests.
Run end-to-end tests only against a disposable WordPress site: the approval test creates an event.
Run `php tests/admin-workflows.php` for isolated approval and upload-validation regression checks.
Run `php tests/form-template.php` for form template regression checks.

## To Lint
Run `npm run lint:php` to check for PHP coding standards violations.
Run `npm run lint:php:fix` to automatically fix PHP coding standards violations.