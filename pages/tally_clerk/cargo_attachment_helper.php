<?php

function ensureCargoUploadDir($path)
{
    if (!is_dir($path)) {
        mkdir($path, 0777, true);
    }
}

function getCargoUploadPaths(): array
{
    $relativeDir = 'uploads/cargos/';
    $absoluteDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'cargos' . DIRECTORY_SEPARATOR;

    return [$absoluteDir, $relativeDir];
}

function handleCargoFileUploads(array $files, string $barcode): ?string
{
    [$uploadDirAbsolute, $uploadDirRelative] = getCargoUploadPaths();
    ensureCargoUploadDir($uploadDirAbsolute);

    $all_images = [];
    $all_documents = [];

    $allowedImageExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $allowedDocExts = ['pdf'];
    $allowedExts = array_merge($allowedImageExts, $allowedDocExts);

    $allowedMimeTypes = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'application/pdf',
    ];

    foreach ($files['name'] as $key => $name) {
        if ($files['error'][$key] !== UPLOAD_ERR_OK) {
            continue;
        }

        $tmp_name = $files['tmp_name'][$key];
        $file_extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if (!in_array($file_extension, $allowedExts, true)) {
            continue;
        }

        $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : null;
        $mimeType = $finfo ? finfo_file($finfo, $tmp_name) : null;
        if ($finfo) {
            finfo_close($finfo);
        }

        if ($mimeType && !in_array($mimeType, $allowedMimeTypes, true)) {
            continue;
        }

        $unique_name = $barcode . '_' . time() . '_' . $key . '.' . $file_extension;
        $upload_path = $uploadDirAbsolute . $unique_name;

        if (move_uploaded_file($tmp_name, $upload_path)) {
            if (in_array($file_extension, $allowedImageExts, true)) {
                $all_images[] = $upload_path;
            } else {
                $all_documents[] = $upload_path;
            }
        }
    }

    // If we have exactly 0 images and 1 document, return the document directly
    if (empty($all_images) && count($all_documents) === 1) {
        return rtrim($uploadDirRelative, '/\\') . '/' . basename($all_documents[0]);
    }

    if (!empty($all_images) || !empty($all_documents)) {
        return createMergedCargoAttachment($all_images, $all_documents, $barcode, $uploadDirAbsolute, $uploadDirRelative);
    }

    return null;
}

function createMergedCargoAttachment(array $images, array $documents, string $barcode, string $uploadDirAbsolute, string $uploadDirRelative): ?string
{
    try {
        $html_content = '<!DOCTYPE html><html><head><title>Cargo Attachments - ' . $barcode . '</title>';
        $html_content .= '<style>body{font-family:Arial,sans-serif;padding:20px;}';
        $html_content .= '.header{text-align:center;border-bottom:2px solid #333;padding-bottom:10px;margin-bottom:20px;}';
        $html_content .= '.file-section{margin:20px 0;padding:10px;border:1px solid #ccc;}';
        $html_content .= '.file-title{font-weight:bold;color:#0066cc;}';
        $html_content .= '.image{max-width:100%;height:auto;margin:10px 0;}';
        $html_content .= '.doc-link{display:inline-block;padding:10px 15px;background:#007bff;color:white;text-decoration:none;border-radius:5px;}';
        $html_content .= '</style></head><body>';

        $html_content .= '<div class="header"><h1>Cargo Attachments</h1><h2>Barcode: ' . $barcode . '</h2>';
        $html_content .= '<p>Generated on: ' . date('Y-m-d H:i:s') . '</p></div>';

        foreach ($images as $image_path) {
            if (!file_exists($image_path)) {
                continue;
            }
            $image_data = base64_encode(file_get_contents($image_path));
            $image_type = pathinfo($image_path, PATHINFO_EXTENSION);
            $html_content .= '<div class="file-section">';
            $html_content .= '<div class="file-title">Image: ' . basename($image_path) . '</div>';
            $html_content .= '<img src="data:image/' . $image_type . ';base64,' . $image_data . '" class="image" />';
            $html_content .= '</div>';
        }

        foreach ($documents as $doc_path) {
            if (!file_exists($doc_path)) {
                continue;
            }
            // Create a relative link to the document
            $doc_filename = basename($doc_path);
            
            // NOTE: The HTML file is in the same directory as the doc, so relative link is just the filename
            $html_content .= '<div class="file-section">';
            $html_content .= '<div class="file-title">Document: ' . $doc_filename . '</div>';
            $html_content .= '<p>File size: ' . number_format(filesize($doc_path) / 1024, 2) . ' KB</p>';
            $html_content .= '<a href="' . $doc_filename . '" class="doc-link" target="_blank">Download/View Document</a>';
            $html_content .= '</div>';
        }

        $html_content .= '</body></html>';

        $merged_filename = $barcode . '_merged_' . time() . '.html';
        $merged_path = $uploadDirAbsolute . $merged_filename;
        file_put_contents($merged_path, $html_content);

        // Delete images as they are embedded, but KEEP documents as they are linked
        foreach ($images as $img) {
            if (file_exists($img)) {
                unlink($img);
            }
        }
        // Do NOT delete documents

        return rtrim($uploadDirRelative, '/\\') . '/' . $merged_filename;
    } catch (Exception $e) {
        $fallback = $images[0] ?? $documents[0] ?? null;
        if ($fallback && file_exists($fallback)) {
            // If merge fails, just return the first available file
            return rtrim($uploadDirRelative, '/\\') . '/' . basename($fallback);
        }
    }

    return null;
}

function deleteExistingAttachment(?string $relativePath): void
{
    if (!$relativePath) {
        return;
    }
    $fullPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . $relativePath;
    if (file_exists($fullPath)) {
        unlink($fullPath);
    }
}

function collectFilesForCargo(array $groupedFiles, int $cargoId): ?array
{
    if (!isset($groupedFiles['name'][$cargoId])) {
        return null;
    }

    $names = $groupedFiles['name'][$cargoId];
    $types = $groupedFiles['type'][$cargoId] ?? [];
    $tmpNames = $groupedFiles['tmp_name'][$cargoId] ?? [];
    $errors = $groupedFiles['error'][$cargoId] ?? [];
    $sizes = $groupedFiles['size'][$cargoId] ?? [];

    $collected = ['name' => [], 'type' => [], 'tmp_name' => [], 'error' => [], 'size' => []];

    foreach ((array) $names as $index => $name) {
        if (!$name || ($errors[$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            continue;
        }

        $collected['name'][] = $name;
        $collected['type'][] = $types[$index] ?? '';
        $collected['tmp_name'][] = $tmpNames[$index] ?? '';
        $collected['error'][] = $errors[$index] ?? UPLOAD_ERR_OK;
        $collected['size'][] = $sizes[$index] ?? 0;
    }

    return empty($collected['name']) ? null : $collected;
}

function cargoHasAttachment(?string $attachmentPath): bool
{
    return !empty($attachmentPath) && strtolower(trim($attachmentPath)) !== 'none' && trim($attachmentPath) !== '-';
}
