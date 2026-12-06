import React from 'react';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AuthScreen from './AuthScreen';
import { RootStackParamList } from '../navigation/types';

type Props = NativeStackScreenProps<RootStackParamList, 'Login'>;

/**
 * Log in — separate page using the new brand UI.
 */
export default function LoginScreen({ navigation }: Props) {
  return (
    <AuthScreen
      mode="login"
      onBack={() => navigation.goBack()}
      onSwitchMode={() => navigation.replace('Register')}
    />
  );
}
