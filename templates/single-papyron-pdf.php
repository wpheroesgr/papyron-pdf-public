<?php
defined('ABSPATH') || exit;

Papyron_Theme_Compat::open();
?>
<main id="primary" class="papyron-single-page">
    <?php while (have_posts()) : the_post(); ?>
        <article <?php post_class('papyron-single-document'); ?>>
            <header class="papyron-single-header">
                <h1><?php the_title(); ?></h1>
            </header>
            <div class="papyron-single-content">
                <?php the_content(); ?>
            </div>
        </article>
    <?php endwhile; ?>
</main>
<?php Papyron_Theme_Compat::close(); ?>
