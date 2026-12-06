import React from 'react';
import { StyleSheet, Text, View } from 'react-native';
import EmberlynLogoMark from './EmberlynLogoMark';

/**
 * Stacked brand lockup — mark above the serif wordmark and italic slogan.
 * Mirrors the brand sheet's "Stacked lockup" treatment.
 */
export default function Logo({ size = 96 }: { size?: number }) {
  return (
    <View style={styles.wrap}>
      <EmberlynLogoMark size={size} />
      <Text style={styles.name}>Emberlyn</Text>
      <Text style={styles.tagline}>The moments between us.</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: {
    alignItems: 'center',
    marginVertical: 32,
  },
  name: {
    fontFamily: 'InstrumentSerif_400Regular',
    fontSize: 46,
    color: '#F2FBF7',
    marginTop: 24,
    letterSpacing: -0.5,
  },
  tagline: {
    fontFamily: 'InstrumentSerif_400Regular_Italic',
    fontSize: 16,
    color: 'rgba(163,214,193,0.85)',
    marginTop: 6,
  },
});
