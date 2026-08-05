<?php

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

?>
<div class="container-fluid">
    <div class="row g-4">
        <div class="col-12">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="card-title"><?php echo Text::_('COM_JWPMIGRATOR_API_HEADING'); ?></h2>
                    <p><?php echo Text::_('COM_JWPMIGRATOR_API_INTRO'); ?></p>

                    <form
                        id="jwpmigrator-api-form"
                        data-authors-url="<?php echo Route::_('index.php?option=com_jwpmigrator&task=api.authors&format=json'); ?>"
                        data-preview-url="<?php echo Route::_('index.php?option=com_jwpmigrator&task=api.preview&format=json'); ?>"
                        data-start-url="<?php echo Route::_('index.php?option=com_jwpmigrator&task=api.start&format=json'); ?>"
                        data-next-url="<?php echo Route::_('index.php?option=com_jwpmigrator&task=api.next&format=json'); ?>"
                        data-skip-url="<?php echo Route::_('index.php?option=com_jwpmigrator&task=api.skip&format=json'); ?>"
                        data-text-loading="<?php echo htmlspecialchars(Text::_('COM_JWPMIGRATOR_API_LOADING'), ENT_QUOTES, 'UTF-8'); ?>"
                        data-text-ready="<?php echo htmlspecialchars(Text::_('COM_JWPMIGRATOR_API_READY'), ENT_QUOTES, 'UTF-8'); ?>"
                        data-text-analyzing="<?php echo htmlspecialchars(Text::_('COM_JWPMIGRATOR_API_ANALYZING'), ENT_QUOTES, 'UTF-8'); ?>"
                        data-text-preview-ready="<?php echo htmlspecialchars(Text::_('COM_JWPMIGRATOR_API_PREVIEW_READY'), ENT_QUOTES, 'UTF-8'); ?>"
                        data-text-starting="<?php echo htmlspecialchars(Text::_('COM_JWPMIGRATOR_API_STARTING'), ENT_QUOTES, 'UTF-8'); ?>"
                        data-text-transferred="<?php echo htmlspecialchars(Text::_('COM_JWPMIGRATOR_API_TRANSFERRED'), ENT_QUOTES, 'UTF-8'); ?>"
                        data-text-warnings="<?php echo htmlspecialchars(Text::_('COM_JWPMIGRATOR_API_WARNINGS'), ENT_QUOTES, 'UTF-8'); ?>"
                        data-text-complete="<?php echo htmlspecialchars(Text::_('COM_JWPMIGRATOR_API_COMPLETE'), ENT_QUOTES, 'UTF-8'); ?>"
                        data-text-complete-errors="<?php echo htmlspecialchars(Text::_('COM_JWPMIGRATOR_API_COMPLETE_ERRORS'), ENT_QUOTES, 'UTF-8'); ?>"
                        data-text-stopped="<?php echo htmlspecialchars(Text::_('COM_JWPMIGRATOR_API_STOPPED'), ENT_QUOTES, 'UTF-8'); ?>"
                        data-text-resume="<?php echo htmlspecialchars(Text::_('COM_JWPMIGRATOR_API_RESUME'), ENT_QUOTES, 'UTF-8'); ?>"
                        data-text-skipped="<?php echo htmlspecialchars(Text::_('COM_JWPMIGRATOR_API_SKIPPED'), ENT_QUOTES, 'UTF-8'); ?>"
                        data-text-active-job="<?php echo htmlspecialchars(Text::_('COM_JWPMIGRATOR_API_ACTIVE_JOB'), ENT_QUOTES, 'UTF-8'); ?>"
                    >
                        <div class="mb-3">
                            <label class="form-label" for="jwpmigrator-wp-url"><?php echo Text::_('COM_JWPMIGRATOR_API_URL'); ?></label>
                            <input class="form-control" id="jwpmigrator-wp-url" name="wp_url" type="url" placeholder="https://www.example.org" required>
                            <div class="form-text"><?php echo Text::_('COM_JWPMIGRATOR_API_URL_HINT'); ?></div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label" for="jwpmigrator-wp-username"><?php echo Text::_('COM_JWPMIGRATOR_API_USERNAME'); ?></label>
                                <input class="form-control" id="jwpmigrator-wp-username" name="wp_username" autocomplete="username" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="jwpmigrator-wp-password"><?php echo Text::_('COM_JWPMIGRATOR_API_PASSWORD'); ?></label>
                                <input class="form-control" id="jwpmigrator-wp-password" name="wp_password" type="password" autocomplete="new-password" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <button class="btn btn-outline-primary" id="jwpmigrator-load-authors" type="button">
                                <span class="icon-users" aria-hidden="true"></span>
                                <?php echo Text::_('COM_JWPMIGRATOR_API_LOAD_AUTHORS'); ?>
                            </button>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="jwpmigrator-wp-author"><?php echo Text::_('COM_JWPMIGRATOR_API_AUTHOR'); ?></label>
                            <select class="form-select" id="jwpmigrator-wp-author" name="wp_author" required disabled>
                                <option value=""><?php echo Text::_('COM_JWPMIGRATOR_API_AUTHOR_PLACEHOLDER'); ?></option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <button class="btn btn-outline-primary" id="jwpmigrator-preview-button" type="button" disabled>
                                <span class="icon-search" aria-hidden="true"></span>
                                <?php echo Text::_('COM_JWPMIGRATOR_API_PREVIEW_BUTTON'); ?>
                            </button>
                            <div class="form-text"><?php echo Text::_('COM_JWPMIGRATOR_API_PREVIEW_HINT'); ?></div>
                        </div>

                        <div class="alert alert-info"><?php echo Text::_('COM_JWPMIGRATOR_API_SECURITY_HINT'); ?></div>

                        <div class="alert alert-warning">
                            <div class="form-check">
                                <input
                                    class="form-check-input"
                                    id="jwpmigrator-wp-certificate-mismatch"
                                    name="wp_allow_certificate_name_mismatch"
                                    type="checkbox"
                                    value="1"
                                >
                                <label class="form-check-label fw-bold" for="jwpmigrator-wp-certificate-mismatch">
                                    <?php echo Text::_('COM_JWPMIGRATOR_API_CERTIFICATE_CONFIRM'); ?>
                                </label>
                            </div>
                            <div class="small mt-2"><?php echo Text::_('COM_JWPMIGRATOR_API_CERTIFICATE_WARNING'); ?></div>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-success btn-lg" id="jwpmigrator-start" type="submit" disabled>
                                <span class="icon-upload" aria-hidden="true"></span>
                                <span class="button-label"><?php echo Text::_('COM_JWPMIGRATOR_API_START'); ?></span>
                            </button>
                            <button class="btn btn-outline-secondary btn-lg d-none" id="jwpmigrator-stop" type="button">
                                <?php echo Text::_('COM_JWPMIGRATOR_API_STOP'); ?>
                            </button>
                            <button class="btn btn-outline-danger btn-lg d-none" id="jwpmigrator-skip" type="button">
                                <?php echo Text::_('COM_JWPMIGRATOR_API_SKIP'); ?>
                            </button>
                        </div>

                        <?php echo HTMLHelper::_('form.token'); ?>
                    </form>

                    <div class="mt-4 d-none" id="jwpmigrator-progress" aria-live="polite">
                        <div class="progress mb-2" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                            <div class="progress-bar" style="width: 0%">0%</div>
                        </div>
                        <div class="alert alert-secondary mb-2" id="jwpmigrator-status"></div>
                        <div class="alert alert-warning mb-2 d-none" id="jwpmigrator-skipped-report">
                            <strong><?php echo Text::_('COM_JWPMIGRATOR_API_SKIPPED_HEADING'); ?></strong>
                            <ul class="mb-0 mt-2" id="jwpmigrator-skipped-items"></ul>
                        </div>
                        <ul class="small mb-0" id="jwpmigrator-log"></ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 d-none" id="jwpmigrator-preview">
            <div class="card">
                <div class="card-body">
                    <h2 class="card-title"><?php echo Text::_('COM_JWPMIGRATOR_API_PREVIEW_HEADING'); ?></h2>
                    <div class="row g-2 mb-3" id="jwpmigrator-preview-summary">
                        <?php foreach ([
                            'articles' => 'COM_JWPMIGRATOR_PREVIEW_ARTICLES',
                            'importable' => 'COM_JWPMIGRATOR_PREVIEW_IMPORTABLE',
                            'publish' => 'COM_JWPMIGRATOR_PREVIEW_PUBLISH',
                            'draft' => 'COM_JWPMIGRATOR_PREVIEW_DRAFT',
                            'future' => 'COM_JWPMIGRATOR_PREVIEW_FUTURE',
                            'skipped' => 'COM_JWPMIGRATOR_PREVIEW_SKIPPED',
                            'covers_found' => 'COM_JWPMIGRATOR_PREVIEW_COVERS_FOUND',
                            'covers_missing' => 'COM_JWPMIGRATOR_PREVIEW_COVERS_MISSING',
                            'articles_without_cover' => 'COM_JWPMIGRATOR_PREVIEW_NO_COVER',
                            'media_missing' => 'COM_JWPMIGRATOR_PREVIEW_MEDIA_MISSING',
                            'auto_resolved' => 'COM_JWPMIGRATOR_PREVIEW_AUTO_RESOLVED',
                            'articles_with_warnings' => 'COM_JWPMIGRATOR_PREVIEW_WARNINGS',
                        ] as $key => $label) : ?>
                            <div class="col-6 col-md-3 col-xl-2">
                                <div class="border rounded p-2 h-100">
                                    <div class="small text-muted"><?php echo Text::_($label); ?></div>
                                    <strong class="fs-4" data-summary-key="<?php echo $key; ?>">0</strong>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <input class="form-control" id="jwpmigrator-preview-search" type="search" placeholder="<?php echo Text::_('COM_JWPMIGRATOR_PREVIEW_SEARCH'); ?>">
                        </div>
                        <div class="col-md-3">
                            <select class="form-select" id="jwpmigrator-preview-status">
                                <option value=""><?php echo Text::_('COM_JWPMIGRATOR_PREVIEW_ALL_STATUS'); ?></option>
                                <option value="publish">publish</option>
                                <option value="draft">draft</option>
                                <option value="future">future</option>
                                <option value="skip">skip</option>
                            </select>
                        </div>
                        <div class="col-md-3 d-flex align-items-center">
                            <div class="form-check">
                                <input class="form-check-input" id="jwpmigrator-preview-warnings" type="checkbox">
                                <label class="form-check-label" for="jwpmigrator-preview-warnings"><?php echo Text::_('COM_JWPMIGRATOR_PREVIEW_WARNINGS_ONLY'); ?></label>
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-striped table-sm align-middle">
                            <thead><tr>
                                <th>ID</th>
                                <th><?php echo Text::_('COM_JWPMIGRATOR_PREVIEW_TITLE'); ?></th>
                                <th><?php echo Text::_('COM_JWPMIGRATOR_PREVIEW_STATUS'); ?></th>
                                <th><?php echo Text::_('COM_JWPMIGRATOR_PREVIEW_CATEGORY'); ?></th>
                                <th><?php echo Text::_('COM_JWPMIGRATOR_PREVIEW_COVER'); ?></th>
                                <th><?php echo Text::_('COM_JWPMIGRATOR_PREVIEW_MEDIA'); ?></th>
                                <th><?php echo Text::_('COM_JWPMIGRATOR_PREVIEW_NOTES'); ?></th>
                            </tr></thead>
                            <tbody id="jwpmigrator-preview-rows"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
HTMLHelper::_(
    'script',
    'administrator/components/com_jwpmigrator/media/js/api-transfer.js',
    ['version' => 'auto'],
    ['defer' => true]
);
?>
