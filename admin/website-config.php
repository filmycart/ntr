<?php
// Shared, read-only frontend helpers and configuration schema. PHP 8+ / MySQLi.
function wcSchema(): array {
    // Field specification: label, type, max length, default, required.
    return [
        'general' => ['title'=>'General Settings','icon'=>'fas fa-globe','fields'=>[
            'site_name'=>['Name','text',120,'Nachiyaar Traders',true],
            'site_title'=>['Title','text',150,'Nachiyaar Traders | Online Store',true],
            'site_url'=>['URL','url',500,'https://nachiyaartraders.in',true],
            'tagline'=>['Tagline','text',200,'',false],
        ]],
        'seo' => ['title'=>'SEO Settings','icon'=>'fas fa-search','switch'=>'indexing_enabled','fields'=>[
            'indexing_enabled'=>['Allow Search Engine Indexing','switch',1,'1',true],
            'meta_title'=>['Meta Title','text',150,'',false],
            'meta_description'=>['Meta Description','textarea',500,'',false],
            'meta_keywords'=>['Meta Keywords','textarea',500,'',false],
            'meta_author'=>['Meta Author','text',120,'',false],
        ]],
        'branding' => ['title'=>'Branding Settings','icon'=>'fas fa-image','fields'=>[
            'logo_url'=>['Logo','image_upload',500,'',false],
            'mobile_logo_url'=>['Logo for Mobile','image_upload',500,'',false],
            'favicon_url'=>['Favicon','image_upload',500,'',false],
            'mobile_favicon_url'=>['Favicon for Mobile','image_upload',500,'',false],
            'footer_copyright'=>['Footer Copyright','text',250,'',false],
        ]],
        'social_meta' => ['title'=>'Open Graph Settings','icon'=>'fas fa-share-alt','switch'=>'social_meta_enabled','fields'=>[
            'social_meta_enabled'=>['Enable Social Metadata','switch',1,'1',true],
            'og_title'=>['OG Title','text',150,'',false],
            'og_description'=>['OG Description','textarea',500,'',false],
            'og_image'=>['OG Image URL / Root-relative Path','asset',500,'',false],
            'twitter_card'=>['X / Twitter Card','card',25,'summary_large_image',true],
            'twitter_site'=>['X / Twitter Handle','handle',16,'',false],
        ]],
        'contact' => ['title'=>'Contact Settings','icon'=>'fas fa-phone','fields'=>[
            'contact_email'=>['Contact Email','email',254,'',false],
            'contact_phone'=>['Mobile Number','phone',30,'',false],
            'whatsapp_number'=>['WhatsApp Number','phone',30,'',false],
            'contact_address'=>['Address','textarea',1000,'',false],
        ]],
        'social' => ['title'=>'Social Media Settings','icon'=>'fas fa-share-square','fields'=>[
            'facebook_url'=>['Facebook URL','url',500,'',false],
            'facebook_fa_class'=>['Facebook FA Class','fa_class',100,'fab fa-facebook-f',false],
            'instagram_url'=>['Instagram URL','url',500,'',false],
            'instagram_fa_class'=>['Instagram FA Class','fa_class',100,'fab fa-instagram',false],
            'youtube_url'=>['YouTube URL','url',500,'',false],
            'youtube_fa_class'=>['YouTube FA Class','fa_class',100,'fab fa-youtube',false],
            'x_url'=>['X URL','url',500,'',false],
            'x_fa_class'=>['X FA Class','fa_class',100,'fab fa-twitter',false],
            'linkedin_url'=>['LinkedIn URL','url',500,'',false],
            'linkedin_fa_class'=>['LinkedIn FA Class','fa_class',100,'fab fa-linkedin-in',false],
        ]],
        'analytics' => ['title'=>'Analytics Settings','icon'=>'fas fa-chart-line','fields'=>[
            'ga_measurement_id'=>['Google Analytics Measurement ID','ga',30,'',false],
            'gtm_container_id'=>['Google Tag Manager Container ID','gtm',30,'',false],
            'google_verification'=>['Google Site Verification Token','verification',200,'',false],
        ]],
    ];
}
// Desktop and mobile logo fields use the same image validation rules.
function wcIsBrandingLogo(string $key): bool {
    return in_array($key, ['logo_url', 'mobile_logo_url'], true);
}
function wcEscape($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function wcLength(string $value): int {
    return function_exists('mb_strlen') ? mb_strlen($value,'UTF-8') : strlen($value);
}
function wcHttpUrl(string $value): bool {
    if (!filter_var($value,FILTER_VALIDATE_URL) || preg_match('/[\x00-\x20\x7f\\\\]/',$value)) return false;
    $p = parse_url($value);
    return is_array($p) && in_array(strtolower($p['scheme'] ?? ''),['http','https'],true)
        && !empty($p['host']) && !isset($p['user']) && !isset($p['pass']);
}
function wcAssetUrl(string $value): bool {
    return wcHttpUrl($value) || (preg_match('~^/(?!/)[^\x00-\x20\x7f\\\\]*$~D',$value) === 1);
}
// Accept a Font Awesome style prefix and one icon class, not HTML or arbitrary CSS classes.
function wcValidFaClass(string $value): bool {
    return preg_match('/^(?:fa|fab|fas|far|fal|fad|fat|fa-brands|fa-solid|fa-regular|fa-light|fa-thin|fa-duotone) fa-[a-z0-9]+(?:-[a-z0-9]+)*$/D', $value) === 1;
}
function wcValidate(string $key, $raw, array $field): string {
    [$label,$type,$max,$default,$required] = $field;
    if (!is_string($raw)) throw new InvalidArgumentException($label.' must be text.');
    $value = trim($raw);
    if ($value === '') {
        if ($required) throw new InvalidArgumentException($label.' is required.');
        return '';
    }
    if (!preg_match('//u',$value) || wcLength($value)>$max || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value)) {
        throw new InvalidArgumentException($label.' contains invalid characters or exceeds '.$max.' characters.');
    }
    $valid = match ($type) {
        'switch' => in_array($value,['0','1'],true),
        'url' => wcHttpUrl($value),
        'fa_class' => wcValidFaClass($value),
        'asset', 'image_upload' => wcAssetUrl($value),
        'email' => filter_var($value,FILTER_VALIDATE_EMAIL)!==false,
        'phone' => preg_match('/^\+?[0-9][0-9 ().-]{5,28}[0-9]$/D',$value)===1,
        'card' => in_array($value,['summary','summary_large_image'],true),
        'handle' => preg_match('/^@[A-Za-z0-9_]{1,15}$/D',$value)===1,
        'ga' => preg_match('/^G-[A-Z0-9]+$/D',$value)===1,
        'gtm' => preg_match('/^GTM-[A-Z0-9]+$/D',$value)===1,
        'verification' => preg_match('/^[A-Za-z0-9_-]+$/D',$value)===1,
        default => true,
    };
    if ($key === 'site_url' && $valid) {
        $p = parse_url($value);
        $valid = !isset($p['query']) && !isset($p['fragment']) && in_array($p['path'] ?? '',['','/'],true);
        $value = rtrim($value,'/');
    }
    if (!$valid) throw new InvalidArgumentException('Invalid '.$label.'.');
    return $value;
}
function wcLoad(mysqli $conn): array {
    $settings = []; $groups = [];
    foreach(wcSchema() as $group=>$section) {
        foreach($section['fields'] as $key=>$field) { $settings[$key]=$field[3]; $groups[$key]=$group; }
    }
    $result = $conn->query('SELECT setting_group, setting_key, setting_value FROM website_settings');
    if (!$result) throw new RuntimeException('Unable to load website settings.');
    while($row=$result->fetch_assoc()) {
        $key=$row['setting_key'];
        if (isset($groups[$key]) && $groups[$key]===$row['setting_group']) $settings[$key]=$row['setting_value'];
    }
    $result->free();
    return $settings;
}
function wcAbsoluteAsset(string $value,string $siteUrl): string {
    if (wcHttpUrl($value)) return $value;
    if (wcAssetUrl($value) && wcHttpUrl($siteUrl)) return rtrim($siteUrl,'/').$value;
    return '';
}
// Pass plain text and absolute page URLs from trusted page logic; never build canonical URLs from HTTP_HOST.
function wcRenderHead(array $s,array $page=[]): void {
    $siteName=(string)($s['site_name']??'');
    $title=(string)($page['title']??(($s['meta_title']??'')?:($s['site_title']??$siteName)));
    $description=(string)($page['description']??($s['meta_description']??''));
    $keywords=(string)($page['keywords']??($s['meta_keywords']??''));
    $siteUrl=(string)($s['site_url']??'');
    $canonical=(string)($page['canonical']??(!empty($page['is_home'])?$siteUrl.'/':''));
    if (!wcHttpUrl($canonical)) $canonical='';
    $robots=(($s['indexing_enabled']??'0')==='1' && empty($page['noindex']))?'index, follow':'noindex, follow';
    $meta=static function(string $attr,string $name,string $value): void {
        if ($value!=='') echo '<meta '.$attr.'="'.wcEscape($name).'" content="'.wcEscape($value).'">'.PHP_EOL;
    };
    echo '<title>'.wcEscape($title).'</title>'.PHP_EOL;
    $meta('name','description',$description);
    $meta('name','keywords',$keywords);
    $meta('name','author',(string)($s['meta_author']??''));
    $meta('name','robots',$robots);
    $meta('name','google-site-verification',(string)($s['google_verification']??''));
    if($canonical!=='') echo '<link rel="canonical" href="'.wcEscape($canonical).'">'.PHP_EOL;
    $favicon=(string)($s['favicon_url']??'');
    if(wcAssetUrl($favicon)) echo '<link rel="icon" href="'.wcEscape($favicon).'">'.PHP_EOL;
    if(($s['social_meta_enabled']??'0')==='1') {
        $ogTitle=(string)($page['og_title']??($page['title']??(($s['og_title']??'')?:$title)));
        $ogDesc=(string)($page['og_description']??($page['description']??(($s['og_description']??'')?:$description)));
        $ogImage=wcAbsoluteAsset((string)($page['image']??($s['og_image']??'')),$siteUrl);
        $meta('property','og:site_name',$siteName);
        $meta('property','og:type',(string)($page['og_type']??'website'));
        $meta('property','og:title',$ogTitle);
        $meta('property','og:description',$ogDesc);
        $meta('property','og:url',$canonical);
        $meta('property','og:image',$ogImage);
        $meta('name','twitter:card',(string)($s['twitter_card']??'summary'));
        $meta('name','twitter:site',(string)($s['twitter_site']??''));
        $meta('name','twitter:title',$ogTitle);
        $meta('name','twitter:description',$ogDesc);
        $meta('name','twitter:image',$ogImage);
    }
}
