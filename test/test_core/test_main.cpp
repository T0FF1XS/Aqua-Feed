#include <unity.h>
#include <cmath>
#include "aquafeed_logic.h"

void setUp(void) {}
void tearDown(void) {}

static void test_valid_device_code_accepts_alphanumeric_dash_underscore(void) {
  TEST_ASSERT_TRUE(isValidDeviceCode("AquaFeeder-1"));
  TEST_ASSERT_TRUE(isValidDeviceCode("abc"));
  TEST_ASSERT_TRUE(isValidDeviceCode("Device_123-XYZ"));
}

static void test_valid_device_code_rejects_invalid_values(void) {
  TEST_ASSERT_FALSE(isValidDeviceCode(NULL));
  TEST_ASSERT_FALSE(isValidDeviceCode(""));
  TEST_ASSERT_FALSE(isValidDeviceCode("ab"));
  TEST_ASSERT_FALSE(isValidDeviceCode("this_device_code_is_way_too_long_to_be_accepted_12345"));
  TEST_ASSERT_FALSE(isValidDeviceCode("bad code"));
  TEST_ASSERT_FALSE(isValidDeviceCode("bad/code"));
  TEST_ASSERT_FALSE(isValidDeviceCode("bad.code"));
}

static void test_water_level_percentage_calculation(void) {
  TEST_ASSERT_FLOAT_WITHIN(0.01f, 100.0f, calculateWaterLevelPercentage(5.0f, 30.0f, 5.0f));
  TEST_ASSERT_FLOAT_WITHIN(0.01f, 0.0f, calculateWaterLevelPercentage(30.0f, 30.0f, 5.0f));
  TEST_ASSERT_FLOAT_WITHIN(0.01f, 50.0f, calculateWaterLevelPercentage(17.5f, 30.0f, 5.0f));
}

static void test_water_level_percentage_clamps_and_handles_invalid_input(void) {
  TEST_ASSERT_FLOAT_WITHIN(0.01f, 0.0f, calculateWaterLevelPercentage(40.0f, 30.0f, 5.0f));
  TEST_ASSERT_FLOAT_WITHIN(0.01f, 100.0f, calculateWaterLevelPercentage(1.0f, 30.0f, 5.0f));
  TEST_ASSERT_FLOAT_WITHIN(0.01f, -1.0f, calculateWaterLevelPercentage(-1.0f, 30.0f, 5.0f));
  TEST_ASSERT_FLOAT_WITHIN(0.01f, -1.0f, calculateWaterLevelPercentage(10.0f, 10.0f, 10.0f));
}

static void test_ph_calculation(void) {
  TEST_ASSERT_FLOAT_WITHIN(0.01f, 7.0f, calculatePh(2.50f, 2.50f, 3.00f));
  TEST_ASSERT_FLOAT_WITHIN(0.01f, 4.0f, calculatePh(3.00f, 2.50f, 3.00f));
  TEST_ASSERT_TRUE(std::isnan(calculatePh(2.50f, 2.50f, 2.50f)));
}

static void run_all_tests(void) {
  UNITY_BEGIN();
  RUN_TEST(test_valid_device_code_accepts_alphanumeric_dash_underscore);
  RUN_TEST(test_valid_device_code_rejects_invalid_values);
  RUN_TEST(test_water_level_percentage_calculation);
  RUN_TEST(test_water_level_percentage_clamps_and_handles_invalid_input);
  RUN_TEST(test_ph_calculation);
  UNITY_END();
}

#ifdef ARDUINO
#include <Arduino.h>

void setup() {
  delay(2000);
  run_all_tests();
}

void loop() {}
#else
int main(int argc, char **argv) {
  (void)argc;
  (void)argv;
  run_all_tests();
  return 0;
}
#endif
