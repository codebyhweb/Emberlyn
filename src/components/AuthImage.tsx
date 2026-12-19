import React, { useEffect, useState } from 'react';
import { Image, ImageProps } from 'react-native';
import TokenStorage from '../services/TokenStorage';

interface AuthImageProps extends Omit<ImageProps, 'source'> {
  uri: string;
}

/**
 * Image that loads through the authenticated /moments/media endpoints.
 * The JWT is attached via headers so media stays private to the couple.
 */
export default function AuthImage({ uri, ...rest }: AuthImageProps) {
  const [token, setToken] = useState<string | null>(null);

  useEffect(() => {
    TokenStorage.getAccessToken().then(setToken);
  }, []);

  return (
    <Image
      {...rest}
      source={{ uri, headers: token ? { Authorization: `Bearer ${token}` } : undefined }}
    />
  );
}
