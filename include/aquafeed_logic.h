#ifndef AQUAFEED_LOGIC_H
#define AQUAFEED_LOGIC_H

#include <ctype.h>
#include <math.h>
#include <stddef.h>

inline float aquafeedClamp(float value, float minValue, float maxValue) {
  if (value < minValue) return minValue;
  if (value > maxValue) return maxValue;
  return value;
}

inline bool isValidDeviceCode(const char* code) {
  if (code == NULL) return false;

  size_t len = 0;
  while (code[len] != '\0') {
    len++;
  }

  if (len < 3 || len > 50) return false;

  for (size_t i = 0; i < len; i++) {
    char c = code[i];
    if (!isalnum((unsigned char)c) && c != '-' && c != '_') return false;
  }

  return true;
}

inline float calculateWaterLevelPercentage(
  float distanceCm,
  float emptyDistanceCm,
  float fullDistanceCm
) {
  if (distanceCm < 0.0f) return -1.0f;

  float range = emptyDistanceCm - fullDistanceCm;
  if (range == 0.0f) return -1.0f;

  float percentage = ((emptyDistanceCm - distanceCm) / range) * 100.0f;
  return aquafeedClamp(percentage, 0.0f, 100.0f);
}

inline float calculatePh(float voltage, float ph7Voltage, float ph4Voltage) {
  float denominator = ph4Voltage - ph7Voltage;
  if (denominator == 0.0f) return NAN;

  return 7.0f + ((voltage - ph7Voltage) * (4.0f - 7.0f) / denominator);
}

#endif
