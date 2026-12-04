<?php
defined('ABSPATH') || exit;

final class Papyron_Elementor_Library_Widget extends \Elementor\Widget_Base {
    public function get_name() { return 'papyron_pdf_library'; }
    public function get_title() { return __('Papyron PDF Library', 'papyron-pdf'); }
    public function get_icon() { return 'eicon-posts-grid'; }
    public function get_categories() { return array('general'); }
    public function get_keywords() { return array('pdf', 'library', 'grid', 'shelf', 'papyron'); }
    public function get_style_depends() { return array('papyron-pdf-category', 'papyron-pdf-library'); }

    protected function register_controls() {
        $this->start_controls_section('content', array('label' => __('Library', 'papyron-pdf')));
        $this->add_control('category_id', array('label' => __('PDF category', 'papyron-pdf'), 'type' => \Elementor\Controls_Manager::SELECT2, 'options' => Papyron_Elementor::category_options(), 'label_block' => true));
        $this->add_control('per_page', array('label' => __('PDFs per page', 'papyron-pdf'), 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 0, 'max' => 100, 'step' => 1, 'default' => 0, 'description' => __('Use 0 to inherit the library default.', 'papyron-pdf')));
        $this->add_control('layout', array('label' => __('Presentation', 'papyron-pdf'), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => '', 'options' => array('' => __('Inherit category or global setting', 'papyron-pdf'), 'grid' => __('Grid', 'papyron-pdf'), 'shelf' => __('Shelf', 'papyron-pdf'))));
        $this->add_control('material', array('label' => __('Shelf material', 'papyron-pdf'), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => '', 'options' => array('' => __('Inherit category or global setting', 'papyron-pdf'), 'wood' => __('Wood', 'papyron-pdf'), 'glass' => __('Glass', 'papyron-pdf'), 'metal' => __('Metal', 'papyron-pdf')), 'condition' => array('layout!' => 'grid')));
        $this->end_controls_section();
    }

    protected function render() {
        Papyron_Categories::enqueue_library_assets();
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared renderer escapes the complete library markup.
        echo Papyron_Elementor::render_library($this->get_settings_for_display());
    }
}
