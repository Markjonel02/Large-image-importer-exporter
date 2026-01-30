<?php
/*
Plugin Name: Image Library Import/Export
Description: Export and import large image libraries in ZIP format.
Version: 1.2
Author: Mark Relles
*/

// Security check
if (!defined('ABSPATH')) exit;

/**
 * Enqueue styles and scripts directly in the plugin
 */
function ilie_enqueue_assets($hook)
{
    // Load assets only on the plugin admin page
    if ($hook !== 'toplevel_page_image-library-import-export') return;

    echo '<style>
        .ilie-wrap {
            max-width: 800px;
            padding: 20px;
            background-color: #f9f9f9;
            border-radius: 8px;
            box-shadow: 0px 4px 12px rgba(0, 0, 0, 0.1);
            font-family: Arial, sans-serif;
        }
        .ilie-wrap h1 {
            font-size: 2rem;
            color: #0073aa;
            text-align: center;
            margin-bottom: 20px;
        }
        .ilie-wrap p {
            text-align: center;
            color: #666;
            font-size: 1.1rem;
            margin-bottom: 30px;
        }
        .ilie-section {
            text-align: center;
            margin-bottom: 30px;
        }
        .ilie-button {
            display: inline-block;
            padding: 12px 24px;
            font-size: 16px;
            font-weight: bold;
            color: #fff;
            background-color: #0073aa;
            border: none;
            border-radius: 5px;
            transition: background-color 0.3s ease, transform 0.3s ease;
            box-shadow: 0px 4px 8px rgba(0, 115, 170, 0.3);
            cursor: pointer;
            text-decoration: none;
        }
        .ilie-button:hover {
            background-color: #005b8c;
            transform: scale(1.05);
        }
        .ilie-file-input {
            margin-top: 10px;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
            width: 100%;
        }
        .ilie-export-button {
            background-color: #28a745;
        }
        .ilie-upload-button {
            background-color: #17a2b8;
        }
        .ilie-export-button:hover {
            background-color: #218838;
        }
        .ilie-upload-button:hover {
            background-color: #138496;
        }
    </style>';

    echo '<script>
        document.addEventListener("DOMContentLoaded", function() {
            const form = document.getElementById("ilie-import-form");
            if (form) {
                form.addEventListener("submit", function(e) {
                    if (!confirm("Are you sure you want to upload and import this ZIP file?")) {
                        e.preventDefault();
                    }
                });
            }
        });
    </script>';
}
add_action('admin_head', 'ilie_enqueue_assets');

/**
 * Create Admin Menu
 */
function ilie_admin_menu()
{
    add_menu_page(
        'Image Library Import/Export',
        'Image Library',
        'manage_options',
        'image-library-import-export',
        'ilie_render_admin_page',
        'dashicons-images-alt2',
        100
    );
}
add_action('admin_menu', 'ilie_admin_menu');

/**
 * Render the Admin Page
 */
function ilie_render_admin_page()
{
?>
    <div class="ilie-wrap">
        <h1>📁 Image Library Import/Export</h1>
        <p>Manage your image library with bulk import and export features.</p>

        <div class="ilie-section">
            <h2>Export Images</h2>
            <a href="<?php echo admin_url('admin-post.php?action=ilie_download_images'); ?>" class="ilie-button ilie-export-button">Download Image Library</a>
        </div>

        <div class="ilie-section">
            <h2>Import Images</h2>
            <form id="ilie-import-form" method="post" enctype="multipart/form-data" action="<?php echo admin_url('admin-post.php?action=ilie_upload_images'); ?>">
                <input type="file" name="zip_file" accept=".zip" class="ilie-file-input" required>
                <button type="submit" class="ilie-button ilie-upload-button">Upload ZIP</button>
            </form>
        </div>
    </div>
<?php
}

/**
 * Export Images as ZIP
 */
function ilie_download_images()
{
    if (!current_user_can('upload_files')) wp_die('Unauthorized.');

    $images = get_posts([
        'post_type' => 'attachment',
        'post_mime_type' => 'image',
        'posts_per_page' => -1,
    ]);

    $zip = new ZipArchive();
    $zip_file = wp_upload_dir()['basedir'] . '/image-library.zip';

    if ($zip->open($zip_file, ZipArchive::CREATE) === TRUE) {
        foreach ($images as $image) {
            $file_path = get_attached_file($image->ID);
            $zip->addFile($file_path, basename($file_path));
        }
        $zip->close();
    } else {
        wp_die('Failed to create ZIP file.');
    }

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename=image-library.zip');
    readfile($zip_file);
    unlink($zip_file);
    exit;
}
add_action('admin_post_ilie_download_images', 'ilie_download_images');

/**
 * Import Images from ZIP
 */
function ilie_upload_images()
{
    if (!current_user_can('upload_files')) wp_die('Unauthorized.');
    if (!isset($_FILES['zip_file'])) wp_die('No file uploaded.');

    $uploaded_file = $_FILES['zip_file'];
    $upload_dir = wp_upload_dir()['path'];
    $zip = new ZipArchive();

    if ($zip->open($uploaded_file['tmp_name']) === TRUE) {
        $zip->extractTo($upload_dir);
        $zip->close();

        $files = glob($upload_dir . '/*');
        foreach ($files as $file) {
            $wp_filetype = wp_check_filetype($file);
            if (in_array($wp_filetype['ext'], ['jpg', 'jpeg', 'png', 'gif'])) {
                $attachment = [
                    'post_mime_type' => $wp_filetype['type'],
                    'post_title' => basename($file),
                    'post_content' => '',
                    'post_status' => 'inherit',
                ];
                $attach_id = wp_insert_attachment($attachment, $file);
                require_once(ABSPATH . 'wp-admin/includes/image.php');
                $attach_data = wp_generate_attachment_metadata($attach_id, $file);
                wp_update_attachment_metadata($attach_id, $attach_data);
            }
        }
    } else {
        wp_die('Failed to open ZIP file.');
    }

    wp_redirect(admin_url('admin.php?page=image-library-import-export&imported=true'));
    exit;
}
add_action('admin_post_ilie_upload_images', 'ilie_upload_images');
