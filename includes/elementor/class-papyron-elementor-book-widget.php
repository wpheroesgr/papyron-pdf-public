<?php
defined('ABSPATH') || exit;

final class Papyron_Elementor_Book_Widget extends \Elementor\Widget_Base {
    public function get_name() { return 'papyron_pdf_book'; }
    public function get_title() { return __('Papyron PDF Book', 'papyron-pdf'); }
    public function get_icon() { return 'eicon-document-file'; }
    public function get_categories() { return array('general'); }
    public function get_keywords() { return array('pdf', 'book', 'viewer', 'papyron'); }
    public function get_script_depends() { return array('papyron-pdf', 'papyron-elementor-preview'); }
    public function get_style_depends() { return array('papyron-pdf'); }

    protected function register_controls() {
        $this->start_controls_section('content', array('label' => __('Book', 'papyron-pdf')));
        $this->add_control('book_id', array('label' => __('PDF book', 'papyron-pdf'), 'type' => \Elementor\Controls_Manager::SELECT2, 'options' => Papyron_Elementor::book_options(), 'label_block' => true));
        $this->add_control('start_page', array('label' => __('Starting page', 'papyron-pdf'), 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 0, 'step' => 1, 'default' => 0, 'description' => __('Use 0 to keep the book default.', 'papyron-pdf')));
        $this->end_controls_section();
    }

    protected function render() {
        Papyron_PDF::register_assets();
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared renderer escapes the complete viewer markup.
        echo Papyron_Elementor::render_book($this->get_settings_for_display());
    }
}
