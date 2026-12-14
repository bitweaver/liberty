<?php
/**
 * $Header$
 *
 * Image processor - extension: php-imagick
 * @package  liberty
 * @subpackage plugins_processor
 * @author   spider <spider@steelsun.com>
 */

/**
 * liberty_imagick_can_thumbnail_image 
 * 
 * @param array $pMimeType 
 * @access public
 * @return TRUE on success, FALSE on failure - mErrors will contain reason for failure
 */
function liberty_imagick_can_thumbnail_image( $pMimeType ) {
	global $gBitSystem;
	$ret = FALSE;
	if( !empty( $pMimeType ) ) {
		// allow images, pdf, and postscript thumbnailing (eps, ai, etc...)
		if( $gBitSystem->isFeatureActive( 'liberty_thumbnail_pdf' )) {
			$ret = preg_match( '/(^image|pdf$|postscript$)/i', $pMimeType );
		} else {
			$ret = preg_match( '/^image/i', $pMimeType );
		}
	}
	return $ret;
}

// ============================================
// ======== Version 2.* of php-imagick ========
// ============================================
function liberty_imagick_resize_image( &$pFileHash ) {
	global $gBitSystem;
	$pFileHash['error'] = NULL;
	$ret = NULL;
	clearstatcache( true, $pFileHash['source_file'] ?? '' );
	if( !empty( $pFileHash['source_file'] ) && file_exists( $pFileHash['source_file'] ) && is_file( $pFileHash['source_file'] ) && (filesize( $pFileHash['source_file'] ) > 0) ) {
		try { 
			$im = new Imagick();
			$im->readImage( $pFileHash['source_file'] );
			if( !$im->valid()) {
				$destFile = liberty_process_generic( $pFileHash, FALSE );
			} else {
				// a thumbnail carries no EXIF, so it shows the picture as its Orientation says
				liberty_imagick_orient( $im );
				$im->setCompressionQuality( $gBitSystem->getConfig( 'liberty_thumbnail_quality', 85 ));
				$iwidth = $im->getImageWidth();
				$iheight = $im->getImageHeight();
				/*
				 * the math on this was bad and the property assignments were bad - those are fixed. 
				 * however this is disabled since its being invoked by default, which prevents the max height
				 * from being enforced on portrait images which is counter intuitive. by default the bounding
				 * rectangle should be enforced. if someone wants this feature, then a flag for this needs to
				 * be created which will likely require some bigger change up stream, like in gThumbSizes and
				 * in liberty_generate_thumbnails()
				 * -wjames5
				if((( $iwidth / $iheight ) < 1 ) && !empty( $pFileHash['max_width'] ) && !empty( $pFileHash['max_height'] )) {
					// we have a portrait image, flip everything
					$temp = $pFileHash['max_height'];
					$pFileHash['max_height'] = $pFileHash['max_width'];
					$pFileHash['max_width'] = $temp;
				}
				 */

				global $gBitSystem;
				$pFileHash['type'] = $gBitSystem->verifyMimeType( $pFileHash['source_file'] );

				// override $mimeExt if we have a custom setting for it
				if( $gBitSystem->isFeatureActive( 'liberty_thumbnail_format' )) {
					$mimeExt = $gBitSystem->getConfig( 'liberty_thumbnail_format' );
				} else {
					$mimeType = strtolower( (string)( $pFileHash['type'] ?? '' ) );
					if( strpos( $mimeType, '/' ) !== FALSE ) {
						list( $type, $mimeExt ) = explode( '/', $mimeType, 2 );
					} else {
						$type = $mimeType;
						$mimeExt = $mimeType;
					}
				}

				if( preg_match( "!(png|gif)!", $mimeExt )) {
					$targetType = $mimeExt;
					$destExt = '.'.$mimeExt;
				} else {
					$targetType = 'jpeg';
					$destExt = '.jpg';
				}

				if( ( empty( $pFileHash['max_width'] ) && empty( $pFileHash['max_height'] ) ) || ( !empty( $pFileHash['max_width'] ) && $pFileHash['max_width'] == MAX_THUMBNAIL_DIMENSION ) || ( !empty( $pFileHash['max_height'] ) && $pFileHash['max_height'] == MAX_THUMBNAIL_DIMENSION ) ) {
					$pFileHash['max_width'] = $iwidth;
					$pFileHash['max_height'] = $iheight;
				} elseif( $iheight && ( $iwidth / $iheight ) < 1 && !empty( $pFileHash['max_width'] ) && !empty( $pFileHash['max_height'] )) {
					// we have a portrait image, flip everything
					$temp = $pFileHash['max_width'];
					$pFileHash['max_height'] = $pFileHash['max_width'];
					$pFileHash['max_width'] = round(( $iwidth / $iheight ) * $pFileHash['max_height'] );
				} elseif( $iwidth && !empty( $pFileHash['max_width'] ) ) {
					$pFileHash['max_height'] = round(( $iheight / $iwidth ) * $pFileHash['max_width'] );
				} elseif( $iheight && !empty( $pFileHash['max_height'] ) ) {
					$pFileHash['max_width'] = round(( $iwidth / $iheight ) * $pFileHash['max_height'] );
				}

				if( !empty( $pFileHash['max_width'] ) && !empty( $pFileHash['max_height'] ) && (( $pFileHash['max_width'] < $iwidth || $pFileHash['max_height'] < $iheight ) || $mimeExt != $targetType )) {
					if( !empty( $pFileHash['dest_file'] ) ) {
						$destFile = $pFileHash['dest_file'];
					} else {
						$destFile = STORAGE_PKG_PATH.$pFileHash['dest_branch'].$pFileHash['dest_base_name'].$destExt;
					}

					if( !empty( $pFileHash['dest_base_name'] ) ) {
						$pFileHash['name'] = $pFileHash['dest_base_name'].$destExt;
					}

					// create thumb and write
					$im->thumbnailImage( (int)$pFileHash['max_width'], (int)$pFileHash['max_height'], TRUE );
					$im->writeImage( $destFile );

					$pFileHash['size'] = filesize( $destFile );
				} else {
					$destFile = liberty_process_generic( $pFileHash, FALSE );
				}
			}

			// destroy object
			$im->destroy();

			$ret = $destFile;
		} catch( ImagickException $e ) {
			bit_error_log( $e->getMessage().' '.$pFileHash['source_file'] );
			$ret = NULL;
		}
	} else {
		$pFileHash['error'] = "No source file to resize";
	}

	return $ret;
}

function liberty_imagick_rotate_image( &$pFileHash ) {
	$ret = FALSE;
	if( !empty( $pFileHash['source_file'] ) && is_file( $pFileHash['source_file'] )) {
		try {
			$im = new Imagick();
			$im->readImage( $pFileHash['source_file'] );
			if( !$im->valid()) {
				$destFile = liberty_process_generic( $pFileHash, FALSE );
			} elseif( empty( $pFileHash['degrees'] ) || !is_numeric( $pFileHash['degrees'] )) {
				$pFileHash['error'] = tra( 'Invalid rotation amount' );
			} else {
				$im->rotateImage( new ImagickPixel(), $pFileHash['degrees'] );
				// The pixels now carry the rotation. A kept EXIF Orientation would
				// make every viewer that honors it rotate the image a second time.
				$im->setImageOrientation( Imagick::ORIENTATION_TOPLEFT );
				$im->writeImage( $pFileHash['source_file'] );
			}
		} catch( ImagickException $e ) {
			$pFileHash['error'] = $e->getMessage();
		}
	} else {
		$pFileHash['error'] = "No source file to resize";
	}

	return( empty( $pFileHash['error'] ));
}

/**
 * Lay an image's pixels down as its EXIF Orientation says, all eight values
 * including the mirrored ones (2, 4, 5, 7), and set Orientation 1. Orientation
 * 6 or 8 on pixels already taller than wide means an earlier rotate turned them
 * and kept the tag: only the tag is reset.
 *
 * @param Imagick $pImagick
 * @return bool TRUE when the pixels changed
 */
function liberty_imagick_orient( $pImagick ) {
	$ret = FALSE;
	$orient = $pImagick->getImageOrientation();
	if( $orient > Imagick::ORIENTATION_TOPLEFT ) {
		$quarterTurn = ( $orient == Imagick::ORIENTATION_RIGHTTOP || $orient == Imagick::ORIENTATION_LEFTBOTTOM );
		if( !( $quarterTurn && $pImagick->getImageHeight() > $pImagick->getImageWidth() )) {
			$pImagick->autoOrient();
			$ret = TRUE;
		}
		$pImagick->setImageOrientation( Imagick::ORIENTATION_TOPLEFT );
	}
	return $ret;
}

/**
 * Turn the stored pixels the way their EXIF Orientation says, all eight values
 * including the mirrored ones (2, 4, 5, 7), and write Orientation 1 (TopLeft).
 * Orientation 6 or 8 on pixels that are already taller than wide means an
 * earlier rotate turned them and kept the tag: only the tag is reset.
 * Sets $pFileHash['oriented'] to TRUE when the pixels changed.
 *
 * @param array $pFileHash source_file
 * @return TRUE on success, FALSE on failure - $pFileHash['error'] says why
 */
function liberty_imagick_auto_orient_image( &$pFileHash ) {
	$pFileHash['error'] = NULL;
	$pFileHash['oriented'] = FALSE;
	if( !empty( $pFileHash['source_file'] ) && is_file( $pFileHash['source_file'] )) {
		try {
			$im = new Imagick( $pFileHash['source_file'] );
			if( $im->getImageOrientation() > Imagick::ORIENTATION_TOPLEFT ) {
				$pFileHash['oriented'] = liberty_imagick_orient( $im );
				$im->writeImage( $pFileHash['source_file'] );
			}
		} catch( ImagickException $e ) {
			$pFileHash['error'] = $e->getMessage();
		}
	} else {
		$pFileHash['error'] = "No source file to orient";
	}

	return( empty( $pFileHash['error'] ));
}

