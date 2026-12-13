// Recreate the Android client config on a clean runner. No service account is needed.
import { readFileSync, writeFileSync } from 'node:fs';

const source = readFileSync('mobile/lib/firebase_options.dart', 'utf8');
const android = source.match(/FirebaseOptions\s+android\s*=\s*FirebaseOptions\(([\s\S]*?)\);/)?.[1];
const gradle = readFileSync('mobile/android/app/build.gradle.kts', 'utf8');
const packageName = gradle.match(/applicationId\s*=\s*"([^"]+)"/)?.[1];
if (!android || !packageName) throw new Error('Missing Android Firebase options or applicationId.');

function field(key) {
  const result = android.match(new RegExp('\\b' + key + '\\s*:\\s*["\\x27]([^"\\x27]+)["\\x27]'));
  if (!result) throw new Error('Missing Firebase Android option: ' + key);
  return result[1];
}

const config = {
  project_info: {
    project_number: field('messagingSenderId'),
    project_id: field('projectId'),
    storage_bucket: field('storageBucket'),
  },
  client: [{
    client_info: {
      mobilesdk_app_id: field('appId'),
      android_client_info: { package_name: packageName },
    },
    oauth_client: [],
    api_key: [{ current_key: field('apiKey') }],
    services: { appinvite_service: { other_platform_oauth_client: [] } },
  }],
  configuration_version: '1',
};

writeFileSync('mobile/android/app/google-services.json', JSON.stringify(config, null, 2) + '\n', { flag: 'wx' });
