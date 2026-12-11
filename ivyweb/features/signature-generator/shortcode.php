<?php
/**
 * Signature Generator — front-end shortcode [ivy_signature_generator]
 *
 * The signature HTML is built for classic desktop Outlook first (Word
 * rendering engine), which also covers new Outlook, Outlook on the web and
 * Thunderbird:
 *   - table-only layout; spacing via <td> padding (Outlook ignores div padding
 *     and image margins)
 *   - Arial first in every font stack (Outlook falls back to Times New Roman
 *     when the first font isn't installed — it does not walk the stack)
 *   - every image has real pixel width + height attributes
 *   - no !important in inline styles
 *
 * Images are linked by their public web URLs. The only way to get the
 * signature into Outlook is the Copy Signature button (paste into Outlook's
 * signature editor).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Signature sizes (px). Images are locked to these widths. */
if ( ! defined( 'ISG_LOGO_WIDTH' ) )  define( 'ISG_LOGO_WIDTH', 85 );
if ( ! defined( 'ISG_AWARD_WIDTH' ) ) define( 'ISG_AWARD_WIDTH', 40 );
if ( ! defined( 'ISG_SIG_WIDTH' ) )   define( 'ISG_SIG_WIDTH', 440 );

/**
 * Read one of the isg_* options as an array regardless of how it was saved.
 */
function isg_get_option_array( $option_name ) {
    $data = get_option( $option_name, array() );
    if ( is_string( $data ) ) {
        return json_decode( $data, true ) ?: array();
    }
    return is_array( $data ) ? $data : array();
}

/**
 * Turn a saved image value (absolute URL or site-relative path) into an absolute URL.
 */
function isg_absolute_url( $url ) {
    $url = trim( (string) $url );
    if ( $url === '' ) return '';
    if ( strpos( $url, '//' ) === 0 ) return 'https:' . $url;
    if ( preg_match( '#^https?://#i', $url ) ) return $url;
    return untrailingslashit( get_site_url() ) . '/' . ltrim( $url, '/' );
}

/**
 * Map an image URL on this site to its file on disk, or '' if it isn't local.
 */
function isg_url_to_path( $url ) {
    $url_path = wp_parse_url( $url, PHP_URL_PATH );
    $url_host = wp_parse_url( $url, PHP_URL_HOST );
    if ( ! $url_path ) return '';

    $candidates = array();

    $uploads = wp_get_upload_dir();
    if ( ! empty( $uploads['baseurl'] ) ) {
        $base_path = wp_parse_url( $uploads['baseurl'], PHP_URL_PATH );
        $base_host = wp_parse_url( $uploads['baseurl'], PHP_URL_HOST );
        if ( $base_path && strpos( $url_path, $base_path ) === 0 && ( ! $url_host || ! $base_host || strcasecmp( $url_host, $base_host ) === 0 ) ) {
            $candidates[] = $uploads['basedir'] . substr( $url_path, strlen( $base_path ) );
        }
    }

    $site_path = (string) wp_parse_url( get_site_url(), PHP_URL_PATH );
    $site_host = wp_parse_url( get_site_url(), PHP_URL_HOST );
    if ( ! $url_host || ! $site_host || strcasecmp( $url_host, $site_host ) === 0 ) {
        $rel = ( $site_path !== '' && strpos( $url_path, $site_path ) === 0 ) ? substr( $url_path, strlen( $site_path ) ) : $url_path;
        $candidates[] = ABSPATH . ltrim( $rel, '/' );
    }

    $root = realpath( ABSPATH );
    foreach ( $candidates as $file ) {
        $real = realpath( rawurldecode( $file ) );
        if ( $real && $root && strpos( $real, $root ) === 0 && is_file( $real ) && is_readable( $real ) ) {
            return $real;
        }
    }
    return '';
}

/**
 * For an image stored on this site, return a copy shrunk to $max_width pixels
 * wide (created once next to the original as {name}-isg{width}.{ext}).
 * Pasted signatures sometimes lose their size attributes and show images at
 * the file's real size, so the file itself must never be big.
 *
 * Returns array( url, path ) of the smaller copy, or null to keep the original
 * (already small enough, not local, or the server can't resize images).
 */
function isg_get_shrunk_image( $url, $path, $max_width ) {
    if ( ! $path || ! is_file( $path ) ) return null;

    $size = @getimagesize( $path );
    if ( ! $size || $size[0] <= $max_width ) return null;

    $info     = pathinfo( $path );
    $ext      = strtolower( $info['extension'] ?? 'png' );
    $new_name = $info['filename'] . '-isg' . $max_width . '.' . $ext;
    $new_path = $info['dirname'] . '/' . $new_name;
    $new_url  = trailingslashit( dirname( $url ) ) . rawurlencode( $new_name );

    // Rebuild the copy if the original was replaced since it was made.
    if ( is_file( $new_path ) && filemtime( $new_path ) >= filemtime( $path ) ) {
        return array( 'url' => $new_url, 'path' => $new_path );
    }

    if ( ! function_exists( 'wp_get_image_editor' ) ) return null;
    $editor = wp_get_image_editor( $path );
    if ( is_wp_error( $editor ) ) return null;
    if ( method_exists( $editor, 'set_quality' ) ) $editor->set_quality( 90 );
    if ( is_wp_error( $editor->resize( $max_width, null, false ) ) ) return null;
    $saved = $editor->save( $new_path );
    if ( is_wp_error( $saved ) || ! is_file( $new_path ) ) return null;

    return array( 'url' => $new_url, 'path' => $new_path );
}

/**
 * Resolve an image: absolute URL, local file path, extension, and the pixel
 * width/height to use when it's displayed at $target_width. Local images are
 * swapped for a copy no wider than 2x $target_width (sharp on high-res
 * screens, never huge if Outlook ignores the size).
 */
function isg_image_info( $url, $target_width ) {
    $url = isg_absolute_url( $url );
    if ( $url === '' ) return null;

    $path = isg_url_to_path( $url );
    $ext  = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
    if ( ! in_array( $ext, array( 'png', 'jpg', 'jpeg', 'gif', 'bmp' ), true ) ) {
        $ext = 'png';
    }

    if ( $path ) {
        $shrunk = isg_get_shrunk_image( $url, $path, $target_width * 2 );
        if ( $shrunk ) {
            $url  = $shrunk['url'];
            $path = $shrunk['path'];
        }
    }

    $size = false;
    if ( $path ) {
        $size = @getimagesize( $path );
    } else {
        // Image hosted elsewhere — fetch it once just to measure it.
        $resp = wp_remote_get( $url, array( 'timeout' => 5 ) );
        if ( ! is_wp_error( $resp ) && wp_remote_retrieve_response_code( $resp ) === 200 ) {
            $size = @getimagesizefromstring( wp_remote_retrieve_body( $resp ) );
        }
    }
    $height = 0;
    if ( $size && $size[0] > 0 && $size[1] > 0 ) {
        $height = (int) round( $size[1] * $target_width / $size[0] );
    }

    return array(
        'url'    => $url,
        'path'   => $path,
        'ext'    => $ext,
        'width'  => (int) $target_width,
        'height' => $height, // 0 = unknown; height attribute is then left off
    );
}

/**
 * Collect everything the signature needs from the form submission.
 * Returns an array of plain values.
 */
function isg_collect_signature_data( $name, $comp, $dept, $title_name, $awards, $include_dept = true ) {
    // Title line = "{Department} {Title}", or just the title when the department is left off.
    $title_line = $include_dept ? trim( ( $dept['shortcode'] ?? '' ) . ' ' . $title_name ) : trim( $title_name );

    $logo = ! empty( $comp['logoImg'] ) ? isg_image_info( $comp['logoImg'], ISG_LOGO_WIDTH ) : null;

    $award_imgs = array();
    foreach ( array_slice( $awards, 0, 2 ) as $award ) {
        if ( empty( $award['awardImg'] ) ) continue;
        $info = isg_image_info( $award['awardImg'], ISG_AWARD_WIDTH );
        if ( $info ) {
            $info['alt']  = $award['awardAlt'] ?? ( $award['awardName'] ?? '' );
            $award_imgs[] = $info;
        }
    }

    return array(
        'name'       => $name,
        'title_line' => $title_line,
        'company'    => $comp['companyName'] ?? '',
        'address1'   => $comp['address_line1'] ?? '',
        'address2'   => $comp['address_line2'] ?? '',
        'phone1'     => $dept['phone1'] ?? '',
        'phone2'     => $dept['phone2'] ?? '',
        'logo_link'  => ! empty( $comp['logoLink'] ) ? $comp['logoLink'] : 'https://ivycomputer.com',
        'logo'       => $logo,
        'awards'     => $award_imgs,
    );
}

/**
 * Build the Outlook-safe signature HTML.
 *
 * @param array $d Data from isg_collect_signature_data().
 */
function isg_build_signature_html( $d ) {
    $lime  = '#ced220';
    $font  = 'Arial, Helvetica, sans-serif';
    $reset = 'mso-line-height-rule:exactly;';

    $img = function( $info, $alt ) {
        $src  = $info['url'];
        $w    = (int) $info['width'];
        $h    = (int) $info['height'];
        $hatt = $h > 0 ? ' height="' . $h . '"' : '';
        $hcss = $h > 0 ? ' height:' . $h . 'px; max-height:' . $h . 'px;' : '';
        // Size set as HTML attributes AND inline CSS (with max-width) so it holds
        // whichever one the mail client reads.
        return '<img src="' . esc_attr( $src ) . '" width="' . $w . '"' . $hatt . ' alt="' . esc_attr( $alt ) . '" border="0" style="display:block; width:' . $w . 'px; max-width:' . $w . 'px;' . $hcss . ' border:0; outline:none; text-decoration:none; -ms-interpolation-mode:bicubic;">';
    };

    // Text rows: [ text-html, size pt, line-height pt, color, bold, padding-top px ]
    $rows = array();
    if ( $d['name'] !== '' )       $rows[] = array( esc_html( $d['name'] ), 16, 20, '#333333', true, 0 );
    if ( $d['title_line'] !== '' ) $rows[] = array( esc_html( $d['title_line'] ), 10, 13, '#444444', false, 0 );
    if ( $d['company'] !== '' )    $rows[] = array( esc_html( $d['company'] ), 10, 13, '#333333', true, 10 );
    if ( $d['address1'] !== '' )   $rows[] = array( esc_html( $d['address1'] ), 8, 11, '#777777', false, 0 );
    if ( $d['address2'] !== '' )   $rows[] = array( esc_html( $d['address2'] ), 8, 11, '#777777', false, 0 );

    $phones = array_filter( array( $d['phone1'], $d['phone2'] ), 'strlen' );
    if ( $phones ) {
        $sep    = ' <span style="color:' . $lime . ';">|</span> ';
        $rows[] = array( implode( $sep, array_map( 'esc_html', $phones ) ), 10, 13, '#333333', true, 10 );
    }
    $rows[] = array( '<a href="https://ivycomputer.com/" style="color:' . $lime . '; text-decoration:none;"><span style="color:' . $lime . '; text-decoration:none;">ivycomputer.com</span></a>', 10, 13, $lime, false, 0 );

    // Left column: logo, then up to two award badges
    $left = '';
    if ( ! empty( $d['logo'] ) ) {
        $left .= '<tr><td align="center" valign="top" style="padding:0;">'
              .  '<a href="' . esc_url( $d['logo_link'] ) . '" style="text-decoration:none;">' . $img( $d['logo'], 'Logo' ) . '</a>'
              .  '</td></tr>';
    }
    if ( ! empty( $d['awards'] ) ) {
        $cells = '';
        foreach ( $d['awards'] as $a ) {
            $cells .= '<td align="center" valign="top" style="padding:0 2px;">' . $img( $a, $a['alt'] ) . '</td>';
        }
        $left .= '<tr><td align="center" valign="top" style="padding:10px 0 0 0;">'
              .  '<table cellpadding="0" cellspacing="0" border="0" role="presentation" style="border-collapse:collapse; mso-table-lspace:0pt; mso-table-rspace:0pt;"><tr>' . $cells . '</tr></table>'
              .  '</td></tr>';
    }

    $right = '';
    foreach ( $rows as $r ) {
        list( $text, $size, $lh, $color, $bold, $pad ) = $r;
        $right .= '<tr><td valign="top" style="padding:' . $pad . 'px 0 0 0; font-family:' . $font . '; font-size:' . $size . 'pt; line-height:' . $lh . 'pt; ' . $reset . ' color:' . $color . ';' . ( $bold ? ' font-weight:bold;' : '' ) . '">' . $text . '</td></tr>';
    }

    // Fixed overall width so the signature can't stretch.
    $sig_w   = ISG_SIG_WIDTH;
    $left_w  = max( ISG_LOGO_WIDTH, ( ISG_AWARD_WIDTH + 4 ) * 2 ); // widest of logo / two badges
    $html  = '<table cellpadding="0" cellspacing="0" border="0" role="presentation" width="' . $sig_w . '" style="width:' . $sig_w . 'px; max-width:' . $sig_w . 'px; border-collapse:collapse; mso-table-lspace:0pt; mso-table-rspace:0pt; table-layout:auto; font-family:' . $font . ';">';
    $html .= '<tr>';
    if ( $left !== '' ) {
        $html .= '<td width="' . ( $left_w + 10 ) . '" valign="top" align="center" style="width:' . ( $left_w + 10 ) . 'px; padding:0 10px 0 0; border-right:3px solid ' . $lime . ';">'
              .  '<table cellpadding="0" cellspacing="0" border="0" role="presentation" width="' . $left_w . '" style="width:' . $left_w . 'px; border-collapse:collapse; mso-table-lspace:0pt; mso-table-rspace:0pt;">' . $left . '</table>'
              .  '</td>';
    }
    $html .= '<td valign="top" align="left" style="padding:0 0 0 12px;">'
          .  '<table cellpadding="0" cellspacing="0" border="0" role="presentation" style="border-collapse:collapse; mso-table-lspace:0pt; mso-table-rspace:0pt;">' . $right . '</table>'
          .  '</td>';
    $html .= '</tr></table>';

    return $html;
}

/**
 * Plain-text version of the signature (one item per line).
 */
function isg_build_signature_lines( $d ) {
    $lines = array( $d['name'], $d['title_line'], '', $d['company'], $d['address1'], $d['address2'] );
    $phones = array_filter( array( $d['phone1'], $d['phone2'] ), 'strlen' );
    if ( $phones ) {
        $lines[] = '';
        $lines[] = implode( ' | ', $phones );
    }
    $lines[] = 'ivycomputer.com';

    // Drop empty lines except single spacers between groups
    $out = array();
    foreach ( $lines as $l ) {
        $l = trim( (string) $l );
        if ( $l === '' && ( ! $out || end( $out ) === '' ) ) continue;
        $out[] = $l;
    }
    while ( $out && end( $out ) === '' ) array_pop( $out );
    return $out;
}

function ivy_signature_generator_shortcode() {
    $companies   = isg_get_option_array( 'isg_companies' );
    $awards      = isg_get_option_array( 'isg_awards' );
    $departments = isg_get_option_array( 'isg_departments' );
    $titles      = isg_get_option_array( 'isg_titles' );

    $output = '';
    $error  = '';

    $posted = function( $key ) {
        return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
    };

    if ( isset( $_POST['isg_submit'] ) ) {
        if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'isg-signature-form' ) ) {
            $error = 'This page expired. Refresh the page and generate your signature again.';
        } else {
            $name     = $posted( 'Name' );
            $comp     = $companies[ $posted( 'Company' ) ] ?? array();
            $dept     = $departments[ $posted( 'Department' ) ] ?? array();
            $title_id = $posted( 'JobTitle' );
            if ( $title_id === '__other' ) {
                $title = $posted( 'CustomTitle' );
            } else {
                $title = ( $title_id !== 'none' && isset( $titles[ $title_id ] ) ) ? ( $titles[ $title_id ]['titleName'] ?? '' ) : '';
            }
            $include_dept = ! empty( $_POST['IncludeDept'] );

            if ( $name === '' ) {
                $error = 'Please enter your name.';
            } elseif ( $title_id === '__other' && $title === '' ) {
                $error = 'Type your title, or pick one from the list.';
            } else {
                $sig_data = isg_collect_signature_data( $name, $comp, $dept, $title, $awards, $include_dept );
                $output   = isg_build_signature_html( $sig_data );
            }
        }
    }

    // Form state for re-rendering. "Include department" defaults to on for list
    // titles and off for "Other"; after a submit, keep whatever the person chose.
    $sel_title       = $posted( 'JobTitle' );
    $is_other        = ( $sel_title === '__other' );
    $include_checked = isset( $_POST['isg_submit'] ) ? ! empty( $_POST['IncludeDept'] ) : true;

    ob_start();
    ?>
<style>
    @import url('https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap');

    .isg-container { max-width: 760px; margin: 24px auto; font-family: 'Roboto', sans-serif; color: #2b2b2b !important; }

    .isg-card { background: #ffffff !important; border: 1px solid #e6e6e6 !important; border-radius: 12px; padding: 28px; margin-bottom: 20px; box-shadow: 0 2px 10px rgba(0,0,0,.05); }
    .isg-card h2 { margin: 0 0 4px; font-size: 1.2em; color: #2b2b2b !important; }
    .isg-card .isg-sub { margin: 0 0 20px; color: #777 !important; font-size: 0.92em; }

    .isg-form label { display: block; font-weight: 600; margin-bottom: 6px; color: #333 !important; font-size: 0.9em; }
    .isg-form select, .isg-form input[type="text"] { width: 100%; padding: 11px 12px; border: 1px solid #dcdcdc !important; background: #fafafa !important; color: #2b2b2b !important; border-radius: 8px; margin-bottom: 16px; font-size: 0.95em; box-sizing: border-box; }
    .isg-form select:focus, .isg-form input[type="text"]:focus { outline: none; border-color: #ced220 !important; background: #fff !important; }

    .isg-form label.isg-check { display: flex; align-items: center; gap: 8px; font-weight: 400; margin: -4px 0 16px; cursor: pointer; }
    .isg-form label.isg-check input { width: auto; margin: 0; }
    .isg-hint { color: #888 !important; font-size: 0.9em; }

    .isg-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
    @media (max-width: 600px) { .isg-grid-2 { grid-template-columns: 1fr; } }

    .isg-submit-btn { background: #2b2b2b; color: #fff; padding: 13px 30px; border: none; border-radius: 8px; cursor: pointer; font-weight: 600; width: 100%; font-size: 0.98em; transition: background .15s ease; }
    .isg-submit-btn:hover { background: #444; }

    .isg-error { margin: 0 0 16px; padding: 10px 14px; border-radius: 8px; background: #fdecea !important; color: #8a1f11 !important; font-size: 0.9em; }

    /* Signature preview: keep it white and stop theme/dark-mode table styles leaking in.
       These rules only affect the on-page preview, not what gets copied. */
    .isg-preview-embed { border-radius: 8px; padding: 20px; margin: 4px 0 22px; display: flex; justify-content: center; background: #ffffff !important; border: 1px solid #eee; overflow-x: auto; }
    .isg-preview-embed table { margin: 0 !important; border: 0 !important; background: transparent !important; }
    .isg-preview-embed tr, .isg-preview-embed td { background: transparent !important; border-top: 0 !important; border-bottom: 0 !important; border-left: 0 !important; }
    .isg-preview-embed img { max-width: none !important; }

    .isg-actions { display: flex; gap: 12px; flex-wrap: wrap; }
    .isg-action-btn { flex: 1; min-width: 200px; text-align: center; padding: 13px; border-radius: 8px; font-weight: 600; font-size: 0.95em; cursor: pointer; text-decoration: none; border: none; transition: opacity .15s ease; }
    .isg-action-btn:hover { opacity: .88; }
    .isg-action-primary { background: #ced220; color: #2b2b2b !important; }

    .isg-help { margin-top: 18px; }
    .isg-help summary { cursor: pointer; font-weight: 600; color: #555 !important; font-size: 0.88em; }
    .isg-help-block { margin-top: 10px; padding: 14px 16px; background: #fbfbfb; border: 1px solid #eee; border-radius: 8px; }
    .isg-help-block h4 { margin: 0 0 6px; font-size: 0.88em; }
    .isg-help-block ol { margin: 0 0 14px 18px; padding: 0; font-size: 0.85em; color: #555 !important; }
    .isg-help-block p { margin: 0 0 14px; font-size: 0.85em; color: #555 !important; }
    .isg-help-block ol:last-child, .isg-help-block p:last-child { margin-bottom: 0; }

    .isg-copy-note { margin-top: 10px; font-size: 0.82em; color: #888 !important; text-align: center; min-height: 1.2em; }
</style>

    <div class="isg-container">
        <div class="isg-card">
            <h2>Create Your Signature</h2>
            <p class="isg-sub">Fill this out and click Generate to build your Outlook signature.</p>
            <?php if ( $error ) : ?>
                <div class="isg-error"><?php echo esc_html( $error ); ?></div>
            <?php endif; ?>
            <form method="POST" class="isg-form">
                <?php wp_nonce_field( 'isg-signature-form' ); ?>
                <div class="isg-grid-2">
                    <div>
                        <label>Full Name</label><input type="text" name="Name" required value="<?php echo esc_attr( $posted( 'Name' ) ); ?>">
                        <label>Company</label>
                        <select name="Company">
                            <?php foreach ( $companies as $id => $c ) : ?>
                                <option value="<?php echo esc_attr( $id ); ?>" <?php selected( $posted( 'Company' ), $id ); ?>><?php echo esc_html( $c['companyName'] ?? '' ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label>Department</label>
                        <select name="Department">
                            <?php foreach ( $departments as $id => $d ) : ?>
                                <option value="<?php echo esc_attr( $id ); ?>" <?php selected( $posted( 'Department' ), $id ); ?>><?php echo esc_html( $d['shortcode'] ?? '' ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label>Job Title</label>
                        <select name="JobTitle" id="isg-title-select">
                            <option value="none">- Select Title -</option>
                            <?php foreach ( $titles as $id => $t ) : ?>
                                <option value="<?php echo esc_attr( $id ); ?>" <?php selected( $sel_title, $id ); ?>><?php echo esc_html( $t['titleName'] ?? '' ); ?></option>
                            <?php endforeach; ?>
                            <option value="__other" <?php selected( $sel_title, '__other' ); ?>>Other (type your own)…</option>
                        </select>
                        <div id="isg-custom-title-wrap"<?php echo $is_other ? '' : ' style="display:none;"'; ?>>
                            <input type="text" name="CustomTitle" id="isg-custom-title" maxlength="80" placeholder="e.g. Technical Writer" value="<?php echo esc_attr( $posted( 'CustomTitle' ) ); ?>">
                        </div>
                        <label class="isg-check"><input type="checkbox" name="IncludeDept" id="isg-include-dept" value="1" <?php checked( $include_checked ); ?>> Include department name before title? </label>
                    </div>
                </div>
                <input type="submit" name="isg_submit" value="Generate Signature" class="isg-submit-btn">
            </form>
            <script>
                (function () {
                    var sel  = document.getElementById('isg-title-select');
                    var wrap = document.getElementById('isg-custom-title-wrap');
                    var box  = document.getElementById('isg-custom-title');
                    var dept = document.getElementById('isg-include-dept');
                    if (!sel || !wrap || !dept) return;
                    sel.addEventListener('change', function () {
                        var other = sel.value === '__other';
                        wrap.style.display = other ? '' : 'none';
                        box.required = other;
                        // Default: department on for list titles, off for a typed title.
                        dept.checked = !other;
                        if (other) box.focus();
                    });
                    box.required = sel.value === '__other';
                })();
            </script>
        </div>

        <?php if ( $output ) : ?>
            <div class="isg-card">
                <h2>Your Signature</h2>
                <p class="isg-sub">Different signature for each business you email from? Just generate again with a different Company selected.</p>

                <div class="isg-preview-embed" id="sig-render"><?php echo $output; // built from escaped values in isg_build_signature_html() ?></div>

                <div class="isg-actions">
                    <button type="button" onclick="isgCopySignature()" class="isg-action-btn isg-action-primary">Copy Signature</button>
                </div>
                <div class="isg-copy-note" id="isg-copy-note"></div>

                <details class="isg-help">
                    <summary>How do I add this to Outlook?</summary>
                    <div class="isg-help-block">
                        <h4>Works in every version of Outlook</h4>
                        <ol>
                            <li>Click <strong>Copy Signature</strong> above.</li>
                            <li>In Outlook, open the signature settings:<br>
                                <em>New Outlook / Outlook on the web:</em> <strong>Settings → Account → Signatures</strong><br>
                                <em>Classic Outlook:</em> <strong>File → Options → Mail → Signatures…</strong></li>
                            <li>Create a new signature, click into the editor box and paste (Ctrl+V). Save.</li>
                        </ol>
                    </div>
                </details>
            </div>

            <script>
                async function isgCopySignature() {
                    const el   = document.getElementById('sig-render');
                    const note = document.getElementById('isg-copy-note');
                    const html = <?php echo wp_json_encode( $output ); ?>;
                    const text = <?php echo wp_json_encode( implode( "\n", isg_build_signature_lines( $sig_data ) ) ); ?>;
                    try {
                        if (window.ClipboardItem && navigator.clipboard && navigator.clipboard.write) {
                            const item = new ClipboardItem({
                                'text/html':  new Blob([html], { type: 'text/html' }),
                                'text/plain': new Blob([text], { type: 'text/plain' })
                            });
                            await navigator.clipboard.write([item]);
                        } else {
                            const range = document.createRange();
                            range.selectNodeContents(el);
                            const sel = window.getSelection();
                            sel.removeAllRanges();
                            sel.addRange(range);
                            document.execCommand('copy');
                            sel.removeAllRanges();
                        }
                        note.textContent = 'Copied! Paste it into Outlook’s signature editor.';
                    } catch (err) {
                        note.textContent = 'Could not copy automatically — select the signature above, press Ctrl+C, then paste it into Outlook.';
                    }
                }
            </script>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode( 'ivy_signature_generator', 'ivy_signature_generator_shortcode' );