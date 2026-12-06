import React from 'react';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AuthScreen from './AuthScreen';
import { RootStackParamList } from '../navigation/types';

type Props = NativeStackScreenProps<RootStackParamList, 'Register'>;

/**
 * Create account — separate page using the new brand UI.
 */
export default function RegisterScreen({ navigation }: Props) {
  return (
    <AuthScreen
      mode="register"
      onBack={() => navigation.goBack()}
      onSwitchMode={() => navigation.replace('Login')}
    />
  );
}
