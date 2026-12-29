<?php
/** Editable fields for each kind of document. Kinds with 'blocks' also accept sections from app/blocks.php. */
$seo = [f('text', 'seo_title', 'Search title', ['help' => 'Shown in search results. Leave empty to use the title.', 'max' => 70, 'group' => 'Search and sharing']),
    f('textarea', 'seo_description', 'Search description', ['max' => 200, 'group' => 'Search and sharing']),
    f('media', 'share_image', 'Sharing image', ['group' => 'Search and sharing']),
    f('bool', 'noindex', 'Hide from search engines', ['group' => 'Search and sharing'])];
$link = fn(array $more = []) => [f('text', 'label', 'Label', ['required' => true, 'max' => 60]), f('link', 'link', 'Goes to'), f('bool', 'new_tab', 'Open in a new tab'), ...$more];
$fonts = ['caprasimo' => 'Caprasimo (storybook)', 'young-serif' => 'Young Serif (literary)', 'bricolage' => 'Bricolage Grotesque (modern)', 'lora' => 'Lora (classic)', 'figtree' => 'Figtree (clean)'];
return [
    'page' => ['label' => 'Page', 'blocks' => true, 'fields' => [
        f('text', 'title', 'Page title', ['required' => true]), f('slug', 'slug', 'Address', ['help' => 'The last part of the web address. If you change it later, the old address redirects here.']),
        f('ref', 'parent', 'Sits under', ['to' => 'page', 'help' => 'Adds a breadcrumb above the page.']), f('bool', 'show_title', 'Show the title at the top of the page', ['default' => true]), ...$seo]],
    'article' => ['label' => 'Article', 'fields' => [
        f('text', 'title', 'Title', ['required' => true]), f('slug', 'slug', 'Address'), f('ref', 'category', 'Category', ['to' => 'article_cat']), f('textarea', 'excerpt', 'Short summary', ['max' => 300]),
        f('media', 'cover', 'Cover image'), f('rich', 'body', 'Article', ['required' => true]), f('text', 'author', 'Author', ['max' => 120]), f('datetime', 'published_on', 'Publish date', ['help' => 'A future date keeps the article hidden until then, once you publish it.']),
        f('bool', 'featured', 'Feature this article'), f('refs', 'products', 'Related products', ['to' => 'product']), f('refs', 'videos', 'Related videos', ['to' => 'video']), ...$seo]],
    'region' => ['label' => 'Shared area', 'blocks' => true, 'fields' => []],
    'block' => ['label' => 'Reusable block', 'blocks' => true, 'fields' => [f('text', 'title', 'Name (staff only)', ['required' => true])]],
    'menu' => ['label' => 'Menu', 'fields' => [f('rows', 'items', 'Links', ['row_label' => 'label', 'max' => 12, 'fields' => $link([f('rows', 'items', 'Links underneath', ['row_label' => 'label', 'max' => 12, 'fields' => $link()])])])]],
    'theme' => ['label' => 'Brand and appearance', 'fields' => [
        f('text', 'site_name', 'Site name', ['required' => true, 'default' => 'The World of Possibilities', 'max' => 80]), f('text', 'tagline', 'Tagline', ['default' => 'Books, ideas and adventures for curious families', 'max' => 140]),
        f('media', 'logo', 'Logo', ['help' => 'Leave empty to use the starter logo.']), f('media', 'logo_light', 'Logo for dark backgrounds'), f('media', 'favicon', 'Browser tab icon', ['help' => 'A square image works best.']), f('media', 'share_image', 'Default sharing image'),
        f('color', 'c_primary', 'Main colour', ['default' => '#2b35af', 'group' => 'Colours']), f('color', 'c_accent', 'Highlight colour', ['default' => '#ffb91d', 'group' => 'Colours', 'help' => 'Main buttons and the sun. Text on it is set to dark or light automatically.']),
        f('color', 'c_warm', 'Second highlight', ['default' => '#f2583e', 'group' => 'Colours']), f('color', 'c_tint', 'Soft background', ['default' => '#e8edff', 'group' => 'Colours']), f('color', 'c_ink', 'Text colour', ['default' => '#1a1c44', 'group' => 'Colours']),
        f('choice', 'font_head', 'Heading font', ['options' => $fonts, 'default' => 'caprasimo', 'group' => 'Type and shape']),
        f('choice', 'font_body', 'Text font', ['options' => ['figtree' => 'Figtree', 'nunito-sans' => 'Nunito Sans', 'atkinson' => 'Atkinson Hyperlegible', 'lora' => 'Lora'], 'default' => 'figtree', 'group' => 'Type and shape']),
        f('choice', 'space', 'Space between sections', ['options' => ['snug' => 'Snug', 'normal' => 'Normal', 'roomy' => 'Roomy'], 'default' => 'normal', 'group' => 'Type and shape']),
        f('choice', 'corners', 'Corners', ['options' => ['square' => 'Square', 'soft' => 'Soft', 'round' => 'Round'], 'default' => 'soft', 'group' => 'Type and shape']),
        f('choice', 'width', 'Page width', ['options' => ['narrow' => 'Narrow', 'normal' => 'Normal', 'wide' => 'Wide'], 'default' => 'normal', 'group' => 'Type and shape'])]],
];
