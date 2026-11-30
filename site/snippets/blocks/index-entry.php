<?php
$panelId = 'index-panel-' . $block->id();
$illustrations = $block->shared('illustration')->toFiles();
$attachments = $block->shared('attachments')->toFiles();
?>

<li class="index-item">
    <button class="index-row" type="button" aria-expanded="false" aria-controls="<?= $panelId ?>">
        <span class="index-title"><?= $block->title()->esc() ?></span>
        <span class="index-info"><?= $block->info()->esc() ?></span>
        <span class="index-category"><?= $block->category()->esc() ?></span>
        <span class="index-date"><?= $block->date()->esc() ?></span>
    </button>
    <div class="index-panel" id="<?= $panelId ?>">
        <div class="index-panel-inner">
            <div class="index-panel-text">
                <?php if ($block->extra()->isNotEmpty()): ?>
                    <div class="index-extra">
                        <?= $block->extra()->kt() ?>
                    </div>
                <?php endif ?>
                <?php if ($block->description()->isNotEmpty()): ?>
                    <div class="index-description">
                        <?= $block->description()->kt() ?>
                    </div>
                <?php endif ?>
                <?php if ($block->shared('link')->isNotEmpty() || $attachments->isNotEmpty()): ?>
                    <ul class="index-links">
                        <?php if ($block->shared('link')->isNotEmpty()): ?>
                            <li><a href="<?= $block->shared('link')->esc('attr') ?>" target="_blank"
                                    rel="noopener"><?= esc(parse_url($block->shared('link')->value(), PHP_URL_HOST) ?: $block->shared('link')->value()) ?></a>
                            </li>
                        <?php endif ?>
                        <?php foreach ($attachments as $file): ?>
                            <li><a href="<?= $file->url() ?>" download>Download</a></li>
                        <?php endforeach ?>
                    </ul>
                <?php endif ?>
            </div>
            <?php if ($illustrations->isNotEmpty()): ?>
                <div class="index-panel-illustration">
                    <figure class="index-gallery">
                        <?php foreach ($illustrations as $illustration): ?>
                            <?= snippet('illustration', ['file' => $illustration, 'sizes' => '(max-width: 800px) 100vw, 50vw']) ?>
                        <?php endforeach ?>
                    </figure>
                    <?php if ($illustrations->count() > 1): ?>
                        <div class="index-gallery-nav">
                            <button class="index-gallery-arrow" type="button" data-direction="-1" aria-label="Previous image"
                                disabled>
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                    <path d="M15 4 7 12l8 8" />
                                </svg>
                            </button>
                            <button class="index-gallery-arrow" type="button" data-direction="1" aria-label="Next image">
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                    <path d="M9 4l8 8-8 8" />
                                </svg>
                            </button>
                        </div>
                    <?php endif ?>
                </div>
            <?php endif ?>
        </div>
    </div>
</li>