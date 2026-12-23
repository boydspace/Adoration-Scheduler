<?php
namespace AdorationScheduler\GitHubUpdates;
defined('ABSPATH') || exit;

const REPO='boydspace/Adoration-Scheduler';
const HOME='https://github.com/'.REPO;
const SLUG='adoration-scheduler';
const MAIN='adoration-scheduler/adoration-scheduler.php';

const RELEASE_CACHE='adoration_scheduler_github_latest_v1';

function plugin_icons() {
    $icon=plugins_url('images/adoration-scheduler-icon.png',__FILE__);
    return ['1x'=>$icon,'2x'=>$icon];
}

add_action('admin_enqueue_scripts',function($screen){
    if ($screen!=='plugins.php') return;
    $selector='.wp-list-table.plugins tr[data-plugin="'.MAIN.'"] .plugin-title > strong';
    wp_add_inline_style('list-tables',$selector.'{display:flex;align-items:center;gap:10px}'.
        $selector.'::before{content:"";flex:0 0 48px;height:48px;border-radius:8px;background:url("'.esc_url_raw(plugin_icons()['1x']).'") center/contain no-repeat}'.
        '@media(max-width:782px){'.$selector.'::before{flex-basis:36px;height:36px}}');
});

// Clear cached results before WordPress checks plugins on the Updates screen.
add_action('load-update-core.php',function(){
    if (($_GET['force-check']??'')!=='1' || !current_user_can('update_plugins')) return;
    delete_site_transient(RELEASE_CACHE);
    delete_site_transient('update_plugins');
},1);

// The Plugins table can render before the first update transient is populated.
// Advertise support only. WordPress still controls permissions, policy and opt-in.
add_filter('all_plugins',function($plugins){
    if (($plugins[MAIN]['UpdateURI']??'')===HOME) $plugins[MAIN]['update-supported']=true;
    return $plugins;
});

function github($path) {
    $response=wp_remote_get('https://api.github.com/repos/'.REPO.$path,[
        'timeout'=>5,'redirection'=>0,'limit_response_size'=>524288,
        'user-agent'=>'Adoration-Scheduler-WordPress-Updater','headers'=>['Accept'=>'application/vnd.github+json']
    ]);
    if (wp_remote_retrieve_response_code($response)!==200) return [];
    $json=json_decode(wp_remote_retrieve_body($response),true);
    return is_array($json)?$json:[];
}

function latest($refresh=false) {
    $key=RELEASE_CACHE;
    $cached=get_site_transient($key);
    if (!$refresh && is_array($cached)) return $cached;
    $repo=github('');
    $result=[];
    if (($repo['owner']['id']??0)===11556839 && ($repo['full_name']??'')===REPO && empty($repo['private'])) {
        $result=release_data(github('/releases/latest'));
    }
    set_site_transient($key,$result,$result?HOUR_IN_SECONDS:10*MINUTE_IN_SECONDS);
    return $result;
}

function release_data($release) {
    $tag=$release['tag_name']??null;
    if (!is_string($tag) || !preg_match('/^(\d+\.\d+\.\d+)$/D',$tag,$match)
        || ($release['draft']??true)!==false || ($release['prerelease']??true)!==false
        || !is_array($release['assets']??null)) return [];
    $url=HOME.'/releases/download/'.$tag.'/adoration-scheduler.zip';
    foreach ($release['assets'] as $asset) {
        if (($asset['name']??'')!=='adoration-scheduler.zip' || ($asset['state']??'')!=='uploaded'
            || ($asset['browser_download_url']??'')!==$url || !is_string($asset['digest']??null)
            || !preg_match('/^sha256:([a-f0-9]{64})$/D',$asset['digest'],$hash)) continue;
        return ['version'=>$match[1],'package'=>$url,'url'=>HOME.'/releases/tag/'.$tag,
            'hash'=>$hash[1],'notes'=>is_string($release['body']??null)?$release['body']:''];
    }
    return [];
}

add_filter('update_plugins_github.com',function($previous,$plugin,$file){
    if ($file!==MAIN || ($plugin['UpdateURI']??'')!==HOME) return $previous;
    $release=latest();
    // WordPress needs a no_update entry to offer the opt-in even between releases.
    if (!$release || !version_compare($release['version'],$plugin['Version'],'>'))
        return ['icons'=>plugin_icons(),'slug'=>SLUG,'version'=>$plugin['Version'],'url'=>HOME,'package'=>''];
    return ['icons'=>plugin_icons(),'slug'=>SLUG,'version'=>$release['version'],'url'=>$release['url'],'package'=>$release['package']];
},10,3);

add_filter('plugins_api',function($result,$action,$args){
    if ($action!=='plugin_information' || ($args->slug??'')!==SLUG) return $result;
    $release=latest();
    if (!$release) return new \WP_Error('adoration_scheduler_release','No verified Adoration Scheduler release is available.');
    return (object)['name'=>'Adoration Scheduler','slug'=>SLUG,'version'=>$release['version'],
        'icons'=>plugin_icons(),'homepage'=>HOME,'download_link'=>$release['package'],'sections'=>[
            'description'=>'<img src="'.esc_url(plugins_url('images/adoration-scheduler-logo.png',__FILE__)).'" width="320" style="max-width:100%;height:auto" alt="Adoration Scheduler"><p>Scheduling for Eucharistic Adoration.</p>',
            'changelog'=>nl2br(esc_html($release['notes']))]];
},10,3);

add_filter('upgrader_pre_download',function($reply,$url,$upgrader,$context){
    // WordPress bulk updates omit action from each plugin's context.
    if (($context['plugin']??'')!==MAIN || ($context['action']??'update')!=='update') return $reply;
    if (is_wp_error($reply)) return $reply;
    $release=latest(true);
    $installed=get_file_data(__DIR__.'/adoration-scheduler.php',['version'=>'Version']);
    if (!$release || $url!==$release['package'] || !version_compare($release['version'],$installed['version'],'>'))
        return new \WP_Error('adoration_scheduler_source','Adoration Scheduler release changed or could not be verified. Check for updates again.');
    $file=download_url($url,90);
    if (is_wp_error($file)) return $file;
    if (!hash_equals($release['hash'],hash_file('sha256',$file))) {
        wp_delete_file($file);
        return new \WP_Error('adoration_scheduler_checksum','Adoration Scheduler ZIP verification failed. Update stopped.');
    }
    $upgrader->skin->options['adoration_scheduler_version']=$release['version'];
    return $file;
},99,4);

add_filter('upgrader_source_selection',function($source,$remote,$upgrader,$context){
    if (is_wp_error($source) || ($context['plugin']??'')!==MAIN || ($context['action']??'update')!=='update') return $source;
    global $wp_filesystem;
    $contents=$wp_filesystem->get_contents(trailingslashit($source).'adoration-scheduler.php');
    if (basename($source)!==SLUG || !$contents || !preg_match('/^\s*\*\s*Version:\s*(\d+\.\d+\.\d+)\s*$/m',$contents,$version)
        || $version[1]!==($upgrader->skin->options['adoration_scheduler_version']??null))
        return new \WP_Error('adoration_scheduler_layout','The Adoration Scheduler package folder or version is incorrect.');
    return $source;
},99,4);
