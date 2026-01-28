<?php
//TODO: Fix cookie support

$USERAGENT = 'Mozilla/5.0 (Windows NT 6.3; WOW64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/43.0.2357.81 Safari/537.36';
$CAINFO = '/app/cacert.pem';
$LOGO_CODE = '<img src="https://i.imgur.com/eQmWDN2.jpg" width=167 height=105 />';
$LIB_PATH = 'LD_LIBRARY_PATH="$LD_LIBRARY_PATH:/app:/app/vendor/lame/lib:/app/vendor/ffmpeg/lib" ';
$FFMPEG_BIN = $LIB_PATH.'/app/vendor/ffmpeg/bin/ffmpeg';
$TEMP_DIR = '/tmp/';  // Must include trailing slash!
$BLOCK_IMAGES = true;

// EXTRACTORS must have a URL safe name, take a URL with a video as input and return the URL of the video
$EXTRACTORS = array(
  'KEEPVID' => function($url){
    $ch = curl_init();
    curl_setopt_array($ch, array(
      CURLOPT_RETURNTRANSFER => 1,
      CURLOPT_URL => 'http://keepvid.com/?url='.urlencode($url),
      CURLOPT_USERAGENT => $GLOBALS['USERAGENT'],
      CURLOPT_FOLLOWLOCATION => 1,
      CURLOPT_HEADER => 0,
      CURLOPT_CAINFO => $GLOBALS['CAINFO']
    ));
    $res = curl_exec($ch);
    curl_close($ch);

    $doc = new DOMDocument();
    @$doc->loadHTML($res);
    $xpath = new DOMXpath($doc);

    $q = "//a[contains(@href,'videoplayback')]";
    return $xpath->query($q)->item(0)->getAttribute('href');
  },
  'BACON_Downloader' => function($url){
    $curl = curl_init($url);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    $res = curl_exec($curl);

    $doc = new DOMDocument();
    @$doc->loadHTML($res);
    $xpath = new DOMXpath($doc);

    $q = "//iframe[contains(@src,'mp4')]";
    $url = $xpath->query($q)->item(0)->getAttribute('src');

    $curl = curl_init($url);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    $vidUrl = curl_exec($curl);

    $vidUrl = substr(strstr($vidUrl, "'file': '"), 9);
    $vidUrl = substr($vidUrl, 0, strpos($vidUrl, "'"));

    return $vidUrl;
  }
);

// FORMATS defines the command line arguments that will get passed to FFMPEG
$FORMATS = array(
  'DS' => '-i VAR_INFILE -f avi -r 12 -s 256x192 -b:v 192k -bt 64k -vcodec mpeg4 -acodec libmp3lame -ar 32000 -ab 128k -ac 2 VAR_OUTFILE.avi',
  'PSP' => ''
);

$INPUT_PREFIX = 'Potato-Input-';
$OUTPUT_PREFIX = 'Potato-Output-';
$OUTPUT_EXTENTIONS = array('avi', 'mp4');

$SPECIAL_GET_VARS = array('u', 'settings');

function hasProtocol($url){ return strpos($url, '//') !== false; };

if(isset($_GET['extractor']) and isset($_GET['u'])){
  $url = $_GET['u'];
  if(substr($url, 0, 2) == '//'){ $url = 'http:'.$url; };
  if(!hasProtocol($url)){ $url = 'http://'.$url; }

  if(array_key_exists($_GET['extractor'], $EXTRACTORS)){
    $vid = $EXTRACTORS[$_GET['extractor']]($url);

    $id = sha1(mt_rand());
    $buf  = '<title>PotatoVideo - Conversion Started</title>';
    $buf .= $LOGO_CODE.'<br>';
    $buf .= 'Your video is being downloaded and converted.<br>';
    $buf .= 'Press the continue button in a few minutes to download your video.<br>';
    $stat_url = $_SERVER['PHP_SELF'].'?stat='.$id;
    $buf .= '<a href="'.$stat_url.'">Continue</a>';

    // Close connection but continue running
    // ob_end_clean();
    // header("Connection: close");
    // ignore_user_abort();
    // ob_start();
    echo $buf;
    // $size = ob_get_length();
    // header("Content-Length: $size");
    // ob_end_flush();
    // flush();
    fastcgi_finish_request();

    set_time_limit(0);

    $ifname = $TEMP_DIR.$INPUT_PREFIX.$id.'.mp4';
    $fp = fopen($ifname, 'w+');
    $ch = curl_init();
    $ch = curl_init();
    curl_setopt_array($ch, array(
      CURLOPT_FILE => $fp,
      CURLOPT_URL => $vid,
      CURLOPT_USERAGENT => $GLOBALS['USERAGENT'],
      CURLOPT_FOLLOWLOCATION => 1,
      CURLOPT_HEADER => 0,
      CURLOPT_CAINFO => $GLOBALS['CAINFO']
    ));

    curl_exec($ch);
    curl_close($ch);
    fclose($fp);

    if(array_key_exists($_GET['format'], $FORMATS)){
      $ofname = $TEMP_DIR.$OUTPUT_PREFIX.$id;
      $cmd = $FFMPEG_BIN.' '.$FORMATS[$_GET['format']];
      $cmd = str_replace('VAR_INFILE', $ifname, $cmd);
      $cmd = str_replace('VAR_OUTFILE', $ofname, $cmd);
      exec($cmd);
    }
  }
} else if(isset($_GET['stat'])){
  $page_code  = $LOGO_CODE.'<br>';
  $page_code .= '<a href="'.$_SERVER['PHP_SELF'].'">Go Home</a><br>';
  $id = $_GET['stat'];
  if(preg_match('/^[0-9a-f]{40}$/i', $id)){
    $page_code .= 'Video ID: '.$id.'<br>';
    $ofname = $TEMP_DIR.$OUTPUT_PREFIX.$id;

    $video_ready = false;
    $dl_url = $_SERVER['PHP_SELF'].'?dl='.$id;
    foreach($OUTPUT_EXTENTIONS as $ext){
      if(file_exists($ofname.'.'.$ext)){
        $page_code .= 'File Size: '.filesize($ofname.'.'.$ext).'<br>';
        $page_code .= 'Press refresh to check the current file size.<br>';
        $page_code .= 'Press download once the file size stops increasing.<br>';
        $page_code .= '<a href="'.$dl_url.'">Download</a><br>';
        $video_ready = true;
        break;
      }
    }

    $page_code .= '-<br>';
    if(!$video_ready){
      $page_code .= 'Please press refresh every few minutes to check if the video is ready.<br>';
    }
    $refresh_url = $_SERVER['PHP_SELF'].'?stat='.$id.'&r='.mt_rand();
    $page_code .= '<a href="'.$refresh_url.'">Refresh</a>';
  } else {
    $page_code .= 'Invalid ID!';
  }

  $doc = new DOMDocument();
  $doc->loadHTML($page_code);
  echo $doc->saveHTML();
} else if(isset($_GET['dl'])){
  $id = $_GET['dl'];
  if(preg_match('/^[0-9a-f]{40}$/i', $id)){
    $ofname = $TEMP_DIR.$OUTPUT_PREFIX.$id;
    foreach($OUTPUT_EXTENTIONS as $ext){
      if(file_exists($ofname.'.'.$ext) and filesize($ofname.'.'.$ext) > 1){
        set_time_limit(0);

        header('Content-Type: application/octet-stream');
        header('Content-Length: '.filesize($ofname.'.'.$ext));
        $fname = $OUTPUT_PREFIX.$id.'.'.$ext;
        header("Content-disposition: attachment; filename=\"".$fname."\"");

        $fp = fopen($ofname.'.'.$ext, 'rb');
        while($buf = fread($fp, 1024)){
          echo $buf;
        }
        fclose($fp);

        break;
      }
    }
  } else {
    echo 'Invalid ID!';
  }
} else if(!isset($_GET['u'])){
  echo '<title>PotatoVideo</title>';
  echo $LOGO_CODE.'<br>';
  echo 'Enter a URL:<br>';
  echo '<form action="'.$_SERVER['PHP_SELF'].'"><input type="text" name="u"><input type="submit" value="Go"></form>';
  echo '<br><br>Quick Links:<br>';
  $links = array('Google' => 'google.com');
  foreach($links as $title => $url){
    echo '<a href="'.$_SERVER['PHP_SELF'].'?u='.urlencode($url).'">'.$title.'</a><br>';
  }
} else {
  // Get the URL (with protocol) and the parent URL
  $url = $_GET['u'];
  if(substr($url, 0, 2) == '//'){ $url = 'http:'.$url; };
  if(!hasProtocol($url)){ $url = 'http://'.$url; }
  $parent = explode('/', $url);
  if(count($parent) > 3){ array_pop($parent); };
  $host = implode('/', array_slice($parent, 0, 3));
  $parent = implode('/', $parent).'/';

  // Process get variables from forms
  $get_string = '?';
  foreach ($_GET as $key => $value) {
    if(!in_array($key, $SPECIAL_GET_VARS)){
      $get_string .= '&'.$key.'='.urlencode($value);
    }
  }
  if(strlen($get_string) > 1){ $url .= $get_string; };

  // Setup the curl handle
  $ch = curl_init();
  curl_setopt_array($ch, array(
    CURLOPT_RETURNTRANSFER => 1,
    CURLOPT_URL => $url,
    CURLOPT_USERAGENT => $USERAGENT,
    CURLOPT_FOLLOWLOCATION => 1,
    CURLOPT_HEADER => 1,
    CURLOPT_CAINFO => $CAINFO
  ));

  // Execute the request and separate the body and header
  $response = curl_exec($ch);
  $header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
  $header = substr($response, 0, $header_size);
  $body = substr($response, $header_size);

  // Header passthru
  $headers = explode("\r\n\r\n", $header);
  $last_header = $headers[count($headers)-2];
  $headers = explode("\r\n", $last_header);
  foreach($headers as $h){
    if(strpos($h, ':') !== False and
      strpos($h, 'Set-Cookie:') === False and
      strpos($h, 'Transfer-Encoding:') === False){
      header($h);
    }
  }

  // Check for non-html resources
  if(strpos($last_header, 'text/html') === False){
    die($body);
  }

  // Load the body as a DOMDocument
  $doc = new DOMDocument();
  @$doc->loadHTML($body);

  // Iterate through elements, remove scripts, update links
  $elems = $doc->getElementsByTagName('*');
  foreach($elems as $elem){
    if($elem->nodeName == 'script'){
      $elem->nodeValue = '';
      $elem->removeAttribute('src');
    }

    if($BLOCK_IMAGES and $elem->nodeName == 'img'){
      $elem->removeAttribute('src');
    }

    if($elem->hasAttribute('src')){
      $src = $elem->getAttribute('src');
      if(substr($src, 0, 1) == '/' and substr($src, 0, 2) != '//'){ $src = $host.$src; }
      if(!hasProtocol($src)){ $src = $parent.$src; }
      $elem->setAttribute('src', $_SERVER['PHP_SELF'].'?u='.urlencode($src));
    }

    if($elem->hasAttribute('href')){
      $href = $elem->getAttribute('href');
      if(substr($href, 0, 1) == '/' and substr($href, 0, 2) != '//'){ $href = $host.$href; }
      if(!hasProtocol($href)){ $href = $parent.$href; }
      $elem->setAttribute('href', $_SERVER['PHP_SELF'].'?u='.urlencode($href));
    }

    if($elem->hasAttribute('action')){
      $act = $elem->getAttribute('action');
      if(substr($act, 0, 1) == '/' and substr($act, 0, 2) != '//'){ $act = $host.$act; }
      if(!hasProtocol($act)){ $act = $parent.$act; }
      if(!$elem->hasAttribute('method') or
        $elem->getAttribute('method') == 'GET'){
        $inp = $doc->createElement('input');
        $inp->setAttribute('type', 'hidden');
        $inp->setAttribute('name', 'u');
        $inp->setAttribute('value', $act);
        $elem->appendChild($inp);
        $elem->setAttribute('action', $_SERVER['PHP_SELF']);
      } else {
        $elem->setAttribute('action', $_SERVER['PHP_SELF'].'?u='.urlencode($act));
      }
    }
  }

  // Add the page header to the body of the document
  $header_code  = $LOGO_CODE.'<br>';
  $header_code .= '<a href="'.$_SERVER['PHP_SELF'].'" class="home_button">Go Home</a><br>';
  $header_code .= '----- Download Options -----<br>';
  foreach(array_keys($EXTRACTORS) as $name){
    $base_url = $_SERVER['REQUEST_URI'].'&extractor='.$name;
    $header_code .= $name;
    foreach(array_keys($FORMATS) as $format){
      $header_code .= ' - <a href="'.$base_url.'&format='.$format.'">'.$format.'</a>';
    }
    $header_code .= '<br>';
  }
  $header_code .= '----------------------------<br>';

  $temp_doc = new DOMDocument();
  $temp_doc->loadHTML($header_code);
  $body = $doc->getElementsByTagName('body')->item(0);
  $first_elem = $body->childNodes->item(0);
  foreach($temp_doc->getElementsByTagName('body')->item(0)->childNodes as $n){
    $body->insertBefore($doc->importNode($n, true), $first_elem);
  }

  // Output the updated document
  echo @$doc->saveHTML();
}

?>
