import fs from 'node:fs';
import path from 'node:path';

/**
 * Upload a file through the action API. The wdio-mediawiki API client only
 * sends form-urlencoded requests, so the multipart upload is done here with
 * the client's session cookies and edit token.
 *
 * @param {Object} api Client from wdio-mediawiki createApiClient()
 * @param {string} filename Target file name, without the File: prefix
 * @param {string} filePath Local path of the file to upload
 * @return {Promise<Object>} The JSON response from the API
 */
export async function uploadFile( api, filename, filePath ) {
	const token = await api.getEditToken();
	// eslint-disable-next-line n/no-unsupported-features/node-builtins
	const formData = new FormData();
	formData.append( 'action', 'upload' );
	formData.append( 'format', 'json' );
	formData.append( 'filename', filename );
	formData.append( 'ignorewarnings', '1' );
	formData.append( 'token', token );
	formData.append(
		'file',
		// eslint-disable-next-line n/no-unsupported-features/node-builtins, security/detect-non-literal-fs-filename
		new Blob( [ fs.readFileSync( filePath ) ] ),
		path.basename( filePath )
	);
	// eslint-disable-next-line n/no-unsupported-features/node-builtins
	const response = await fetch( `${ browser.options.baseUrl }/api.php`, {
		method: 'POST',
		headers: { Cookie: api.cookies.toHeader() },
		body: formData
	} );
	const data = await response.json();
	if ( data.error || !data.upload || data.upload.result !== 'Success' ) {
		throw new Error( `Upload of ${ filename } failed: ${ JSON.stringify( data ) }` );
	}
	return data;
}
