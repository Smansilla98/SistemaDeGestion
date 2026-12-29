import { Linking } from 'react-native';

import { getEnv } from '@/core/config/env';
import { Button } from '@/ui';

/** Política de privacidad publicada en la web (`/privacidad`). Las tiendas piden que se vea desde la app. */
export function PrivacyLink() {
  const url = `${getEnv().apiUrl.replace(/\/api\/?$/, '').replace(/\/$/, '')}/privacidad`;
  return <Button label="Política de privacidad" icon="shield-checkmark-outline" variant="ghost" onPress={() => void Linking.openURL(url)} />;
}
