<?php
namespace AdorationScheduler\EmailDesign;

use AdorationScheduler\Admin\Pages\EmailTemplatesPage;
use AdorationScheduler\Services\NotificationService;
defined('ABSPATH') || exit;

const EMAIL_DESIGN='adoration_scheduler_email_design';
const EMAIL_FONTS=['clean'=>'Arial, Helvetica, sans-serif','classic'=>'Georgia, serif','modern'=>'Verdana, sans-serif'];
const EMAIL_PRESETS=[
    'Parish classic'=>['header'=>'#203451','accent'=>'#433da1','canvas'=>'#edf0f7','ink'=>'#203451','font'=>'clean','align'=>'center','radius'=>10],
    'Sunday bulletin'=>['header'=>'#65263f','accent'=>'#88304e','canvas'=>'#f6f1e9','ink'=>'#392933','font'=>'classic','align'=>'left','radius'=>2],
    'Simple light'=>['header'=>'#ffffff','accent'=>'#294d92','canvas'=>'#f3f5fa','ink'=>'#202e46','font'=>'modern','align'=>'left','radius'=>6],
];
function email_defaults() {
    return EMAIL_PRESETS['Parish classic']+[
        'enabled'=>false,'title'=>'[parish]','subtitle'=>'Eucharistic Adoration','logo'=>'adoration_scheduler',
        'image'=>0,'banner'=>0,'size'=>16,'width'=>600,'padding'=>28,
        'footer'=>"Thank you for spending time in Adoration.\n[parish]",'website'=>true,
    ];
}

function email_design(array $input) {
    $d=email_defaults();
    foreach ($d as $k=>$default) {
        if (!array_key_exists($k,$input)) continue;
        $v=$input[$k];
        require_valid(is_scalar($v),'Invalid design value.');
        if (is_bool($default)) $d[$k]=!empty($v);
        elseif (is_int($default)) $d[$k]=absint($v);
        elseif ($default[0]==='#') {
            require_valid(preg_match('/^#[0-9a-f]{6}$/iD',$v),'Choose a valid color.');
            $d[$k]=(string)$v;
        } else {
            $d[$k]=$k==='footer'?sanitize_textarea_field($v):sanitize_text_field($v);
            require_valid(strlen($d[$k])<=1200,'Shorten the header or footer text.');
        }
    }
    foreach (['font'=>array_keys(EMAIL_FONTS),'align'=>['left','center'],'logo'=>['adoration_scheduler','parish','custom','none']] as $k=>$values)
        require_valid(in_array($d[$k],$values,true),'Choose a listed design option.');
    foreach (['size'=>[14,22],'width'=>[480,720],'padding'=>[12,44],'radius'=>[0,24]] as $k=>[$min,$max])
        require_valid($d[$k]>=$min && $d[$k]<=$max,'Choose a value within the displayed range.');
    return $d;
}

// Pick the higher contrast text color for a solid header or button.
function email_contrast($hex) {
    $l=0;
    foreach ([.2126,.7152,.0722] as $i=>$weight) {
        $v=hexdec(substr($hex,1+2*$i,2))/255;
        $l+=$weight*($v<=.04045?$v/12.92:(($v+.055)/1.055)**2.4);
    }
    return $l>.179?'#000000':'#ffffff';
}

function email_art($id,$size) {
    if (!$id || get_post_status($id)!=='publish' || !wp_attachment_is_image($id)) return '';
    return wp_get_attachment_image_url($id,$size)?:'';
}

function email_plain_markup($body,$d) {
    $lines=preg_split('/\R/u',$body)?:[$body];
    foreach ($lines as &$line) {
        $url=trim($line);
        $line=htmlspecialchars($line,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        if (!preg_match('~^https?://[^\s<>"\x27]+$~iD',$url)) continue;
        $href=esc_url($url,['http','https']);
        if (!$href) continue;
        if (wp_parse_url($url,PHP_URL_HOST)===wp_parse_url(home_url('/'),PHP_URL_HOST)) {
            $label=match(true) {
                str_contains($url,'checkin') || str_contains($url,'check-in')=>'Check in',
                str_contains($url,'/my-adoration/')=>'Open My Adoration',
                str_contains($url,'/wp-admin/')=>'Open dashboard',
                default=>'Open link',
            };
            $line='<a href="'.$href.'" style="display:inline-block;background-color:'.$d['accent'].';color:'.email_contrast($d['accent']).';padding:12px 20px;border-radius:'.$d['radius'].'px;font-weight:bold;text-decoration:none">'.$label.'</a>';
        } else $line='<a style="color:inherit;text-decoration:underline" href="'.$href.'">'.$line.'</a>';
    }
    return implode("<br>\n",$lines);
}

function email_layout($d,$body,$html) {
    $tokens=['[parish]'=>get_bloginfo('name'),'[website]'=>home_url('/')];
    $title=strtr($d['title'],$tokens);
    $subtitle=strtr($d['subtitle'],$tokens);
    $footer=strtr($d['footer'],$tokens);
    $logo=match($d['logo']) {
        'adoration_scheduler'=>ADORATION_SCHEDULER_URL.'images/adoration-scheduler-icon.png',
        'parish'=>email_art((int)get_theme_mod('custom_logo'),'medium'),
        'custom'=>email_art($d['image'],'medium'),
        default=>'',
    };
    $banner=email_art($d['banner'],'large');
    $fg=email_contrast($d['header']);
    $font=EMAIL_FONTS[$d['font']];
    $table='role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%"';
    $head='';
    if ($logo) $head.='<img src="'.esc_url($logo).'" alt="" width="72" style="width:72px;max-width:100%;height:auto;border-radius:10px">';
    if ($title!=='') $head.='<div style="padding-top:8px;font-size:24px;line-height:1.3;font-weight:bold">'.esc_html($title).'</div>';
    if ($subtitle!=='') $head.='<div style="padding-top:5px;font-size:14px">'.esc_html($subtitle).'</div>';
    $out='<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:0">';
    $out.='<table '.$table.' bgcolor="'.$d['canvas'].'"><tr><td align="center" style="padding:20px 10px">';
    $out.='<table '.$table.' bgcolor="#ffffff" style="max-width:'.$d['width'].'px;font-family:'.$font.';border-radius:'.$d['radius'].'px;overflow:hidden">';
    if ($head!=='') $out.='<tr><td align="'.$d['align'].'" bgcolor="'.$d['header'].'" style="padding:22px;color:'.$fg.';overflow-wrap:anywhere">'.$head.'</td></tr>';
    if ($banner) $out.='<tr><td><img alt="" src="'.esc_url($banner).'" width="'.$d['width'].'" style="display:block;width:100%;height:auto"></td></tr>';
    $out.='<tr><td style="padding:'.$d['padding'].'px;color:'.$d['ink'].';font-size:'.$d['size'].'px;line-height:1.6;overflow-wrap:anywhere;word-break:break-word">'.($html?$body:email_plain_markup($body,$d)).'</td></tr>';
    $bottom=nl2br(esc_html($footer));
    if ($d['website']) $bottom.='<div style="padding-top:8px"><a href="'.esc_url(home_url('/')).'" style="color:'.$d['ink'].'">Visit our parish website</a></div>';
    if ($bottom!=='') $out.='<tr><td align="'.$d['align'].'" style="padding:20px;border-top:1px solid #dfdfdf;font-size:14px;line-height:1.6;color:'.$d['ink'].'">'.$bottom.'</td></tr>';
    $out.='</table></td></tr></table></body></html>';
    $plain=$body;
    if ($html) {
        $plain=preg_replace('~<a\b[^>]*href=["\x27]([^"\x27]+)["\x27][^>]*>(.*?)</a>~is','$2 ($1)',$body);
        $plain=html_entity_decode(wp_strip_all_tags(preg_replace('~<br\s*/?>|</(?:p|li|div)>~i',"\n",$plain)),ENT_QUOTES|ENT_HTML5,'UTF-8');
    }
    return [$out,trim("$title\n$subtitle\n\n$plain\n\n$footer".($d['website']?"\n".home_url('/'):""))];
}

function email_dispatch($to,$subject,$body,$headers,$preview=null) {
    $settings=$preview??get_option(EMAIL_DESIGN,[]);
    if (!$preview && empty($settings['enabled'])) return wp_mail($to,$subject,$body,$headers);
    try {
        $html=false;
        $other=[];
        foreach (is_string($headers)?preg_split('/\r?\n/',$headers):(array)$headers as $header) {
            if (stripos($header,'Content-Type:')===0) $html=stripos($header,'text/html')!==false;
            else $other[]=$header;
        }
        [$markup,$plain]=email_layout(email_design($settings),$body,$html);
    } catch (\Throwable $e) {
        if ($preview) throw $e;
        return wp_mail($to,$subject,$body,$headers);
    }
    $other[]='Content-Type: text/html; charset=UTF-8';
    $used=null;
    $alternative=static function($mailer) use ($markup,$plain,&$used) {
        if ($mailer->Body===$markup && $mailer->AltBody==='') {
            $mailer->AltBody=$plain;
            $used=$mailer;
        }
    };
    add_action('phpmailer_init',$alternative);
    try { return wp_mail($to,$subject,$markup,$other); }
    finally {
        remove_action('phpmailer_init',$alternative);
        if ($used && $used->AltBody===$plain) $used->AltBody='';
    }
}

function require_valid($valid,$message) {
    if (!$valid) throw new \InvalidArgumentException($message);
}

function field($key) {
    return isset($_POST[$key]) && is_string($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
}

function hidden($key,$value) {
    echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($value).'">';
}

function input($label,$key,$value) {
    echo '<label>'.esc_html($label).'<input type="text" name="'.esc_attr($key).'" value="'.esc_attr($value).'"></label>';
}

function dropdown($key,$options,$value) {
    echo '<select name="'.esc_attr($key).'">';
    foreach ($options as $id=>$label)
        echo '<option value="'.esc_attr($id).'" '.selected($value,$id,false).'>'.esc_html($label).'</option>';
    echo '</select>';
}

function handle_request() {
    if (!current_user_can('manage_options') || !check_ajax_referer('adoration_scheduler_email_design','nonce',false))
        wp_send_json_error('Sign in as a WordPress administrator and reload the designer.',403);
    try {
        $op=field('mode');
        require_valid(in_array($op,['preview','save','test'],true),'Unknown action.');
        $input=wp_unslash($_POST['design']??null);
        require_valid(is_array($input) && !array_diff_key(email_defaults(),$input),'Incomplete design. Reload this page.');
        $d=email_design($input);
        foreach (['image','banner'] as $field) {
            if (!$d[$field]) continue;
            require_valid(current_user_can('read_post',$d[$field]) && email_art($d[$field],'medium'),'Choose a published Media Library image.');
        }
        if ($op==='test' || ($op==='save' && $d['enabled'])) {
            require_valid($d['logo']!=='custom' || $d['image'],'Choose your custom logo.');
            require_valid($d['logo']!=='parish' || email_art((int)get_theme_mod('custom_logo'),'medium'),'Set a site logo in WordPress or choose another logo.');
        }
        if ($op==='save') {
            $old=get_option(EMAIL_DESIGN,[]);
            require_valid(field('revision')===md5(serialize($old)),'The saved design changed. Reload before saving.');
            if ($old!==$d) {
                require_valid(update_option(EMAIL_DESIGN,$d,false),'Could not save the email design.');
            }
            wp_send_json_success(['revision'=>md5(serialize($d)),'message'=>$d['enabled']?'Saved. New Adoration Scheduler emails will use this design.':'Saved. Email styling is off.']);
        }
        $sample=field('sample');
        require_valid(isset(EmailTemplatesPage::design_samples()[$sample]),'Choose a template.');
        if ($op==='test') {
            $to=wp_get_current_user()->user_email;
            require_valid(is_email($to) && NotificationService::send_test_template($sample,$to,0,$d),'Test failed. Check the email log.');
            wp_send_json_success(['message'=>'WordPress accepted the test email for '.$to.'.']);
        }
        [$subject,$body]=NotificationService::preview_template($sample);
        wp_send_json_success(['subject'=>$subject,'html'=>email_layout($d,$body,false)[0]]);
    } catch (\InvalidArgumentException $e) {
        wp_send_json_error($e->getMessage(),400);
    }
}

function email_designer_screen() {
    if (!current_user_can('manage_options')) return;
    $saved=get_option(EMAIL_DESIGN,[]);
    $d=email_design($saved);
    $samples=EmailTemplatesPage::design_samples();
    $config=['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('adoration_scheduler_email_design'),
        'revision'=>md5(serialize($saved)),'presets'=>EMAIL_PRESETS,'defaults'=>email_defaults()];
    ?>
    <section class="as-design" data-adoration-design="<?php echo esc_attr(wp_json_encode($config)); ?>">
        <h2>Email Template Designer</h2>
        <p>Design all Adoration Scheduler emails here. Edit the wording in the other tabs.</p>
        <form class="as-design-grid" method="post">
            <div class="as-design-tools">
                <label><input type="checkbox" name="enabled" <?php checked($d['enabled']); ?>> Use this design for outgoing emails</label>
                <p>Leave off while another plugin styles your email. You can still preview and test.</p>
                <h3>Starting designs</h3>
                <div class="as-presets">
                <?php foreach (EMAIL_PRESETS as $label=>$preset) {
                    echo '<button type="button" data-preset="'.esc_attr($label).'"><span style="background:'.$preset['header'].';border-bottom:5px solid '.$preset['accent'].'"></span>'.esc_html($label).'</button>';
                } ?>
                </div>
                <details open><summary>Header &amp; images</summary>
                    <?php input('Heading','title',$d['title']); input('Subtitle','subtitle',$d['subtitle']); ?>
                    <label>Logo<?php dropdown('logo',['adoration_scheduler'=>'Adoration Scheduler','parish'=>'WordPress site logo','custom'=>'Media Library','none'=>'No logo'],$d['logo']); ?></label>
                    <?php foreach (['image'=>'logo','banner'=>'banner'] as $field=>$label) {
                        echo '<div class="as-art" data-art="'.$field.'">';
                        hidden($field,$d[$field]);
                        $thumb=email_art($d[$field],'thumbnail');
                        echo '<img alt="" '.($thumb?'src="'.esc_url($thumb).'"':'hidden').'><button class="button" type="button" data-pick-art>Choose '.$label.'</button><button type="button" class="button" data-clear-art>Remove</button></div>';
                    } ?>
                    <label>Header &amp; footer alignment<?php dropdown('align',['center'=>'Center','left'=>'Left'],$d['align']); ?></label>
                </details>
                <details><summary>Colors &amp; typography</summary>
                    <?php foreach (['header'=>'Header','canvas'=>'Background','ink'=>'Body text','accent'=>'Link buttons'] as $k=>$label)
                        echo '<label class="as-swatch">'.esc_html($label).'<input type="color" name="'.$k.'" value="'.esc_attr($d[$k]).'"></label>'; ?>
                    <label>Font<?php dropdown('font',['clean'=>'Arial','classic'=>'Georgia','modern'=>'Verdana'],$d['font']); ?></label>
                    <p>Header and button text automatically switch between black and white for contrast.</p>
                </details>
                <details><summary>Size &amp; spacing</summary>
                    <?php foreach (['size'=>['Text',14,22],'width'=>['Email width',480,720],'padding'=>['Body padding',12,44],'radius'=>['Rounded corners',0,24]] as $k=>[$label,$min,$max])
                        echo '<label>'.$label.' <output>'.$d[$k].' px</output><input type="range" name="'.$k.'" min="'.$min.'" max="'.$max.'" value="'.$d[$k].'"></label>'; ?>
                </details>
                <details><summary>Footer</summary>
                    <label>Footer text<textarea name="footer" rows="4"><?php echo esc_textarea($d['footer']); ?></textarea></label>
                    <label><input type="checkbox" name="website" <?php checked($d['website']); ?>> Link to the parish website</label>
                </details>
                <p>Use [parish] or [website] in the heading, subtitle or footer.</p>
                <div class="line"><button class="button button-primary" type="submit">Save design</button>
                <button type="button" class="button" data-restore-design>Restore defaults</button></div>
            </div>
            <div class="as-design-preview">
                <label>Preview with sample information<?php dropdown('sample',$samples,'signup_confirmation'); ?></label>
                <div class="line"><button class="button" type="button" data-width="desktop" aria-pressed="true">Desktop</button>
                <button class="button" type="button" data-width="mobile" aria-pressed="false">Mobile</button>
                <button class="button" type="button" data-test-design>Send test to myself</button></div>
                <small>Tests use the unsaved design and go to <?php echo esc_html(wp_get_current_user()->user_email); ?>.</small>
                <div role="status" aria-live="polite"></div>
                <div class="as-subject"></div>
                <iframe sandbox title="Sample email preview" referrerpolicy="no-referrer"></iframe>
            </div>
        </form>
    </section>
    <?php
}
