#include <ESP32Servo.h>
#include <OneWire.h>
#include <DallasTemperature.h>

#include "aquafeed_logic.h"

// AQUAFEED - ESP32 USB VERSION
// No Wi-Fi. The ESP32 talks to the PC over USB (Serial),
// and bridge.py on the PC sends the data to localhost.
//
// Serial output : DATA,temperature,water_level,ph,ph_voltage
// Serial input  : FEED  (feeds the fish, then replies FED)

// Pins
#define SERVO_PIN 18
#define TRIG_PIN 25
#define ECHO_PIN 26
#define TEMP_PIN 4
#define PH_PIN 34

// Sensors
Servo feederServo;
OneWire oneWire(TEMP_PIN);
DallasTemperature tempSensor(&oneWire);

// Water level calibration (cm from sensor)
float EMPTY_DISTANCE_CM = 30.0;
float FULL_DISTANCE_CM = 5.0;

// pH calibration
float PH7_VOLTAGE = 2.50;
float PH4_VOLTAGE = 3.00;

// Feeder servo
int SERVO_CLOSED_ANGLE = 0;
int SERVO_OPEN_ANGLE = 90;

// Send readings every 10 seconds
unsigned long lastSend = 0;
const unsigned long SEND_INTERVAL = 10000;

float readTemperature() {
  tempSensor.requestTemperatures();
  float t = tempSensor.getTempCByIndex(0);
  if (t == DEVICE_DISCONNECTED_C) return -999.0;
  return t;
}

float readDistance() {
  digitalWrite(TRIG_PIN, LOW);
  delayMicroseconds(3);
  digitalWrite(TRIG_PIN, HIGH);
  delayMicroseconds(10);
  digitalWrite(TRIG_PIN, LOW);

  unsigned long duration = pulseIn(ECHO_PIN, HIGH, 30000);
  if (duration == 0) return -1.0;
  return duration * 0.0343 / 2.0;
}

float readWaterLevel() {
  return calculateWaterLevelPercentage(readDistance(), EMPTY_DISTANCE_CM, FULL_DISTANCE_CM);
}

float phVoltage = 0;

float readPH() {
  long total = 0;
  for (int i = 0; i < 20; i++) {
    total += analogReadMilliVolts(PH_PIN);
    delay(10);
  }
  // x2 because the 5.1k + 5.1k divider halves the voltage
  float voltage = (total / 20.0) / 1000.0 * 2.0;
  phVoltage = voltage;
  return calculatePh(voltage, PH7_VOLTAGE, PH4_VOLTAGE);
}

void feedFish() {
  feederServo.write(SERVO_OPEN_ANGLE);
  delay(1000);
  feederServo.write(SERVO_CLOSED_ANGLE);
  delay(500);
}

void setup() {
  Serial.begin(115200);
  Serial.setTimeout(50);

  pinMode(TRIG_PIN, OUTPUT);
  pinMode(ECHO_PIN, INPUT);

  analogReadResolution(12);
  analogSetPinAttenuation(PH_PIN, ADC_11db);

  tempSensor.begin();

  feederServo.setPeriodHertz(50);
  feederServo.attach(SERVO_PIN, 500, 2400);
  feederServo.write(SERVO_CLOSED_ANGLE);

  Serial.println("READY");
}

void loop() {
  // Command from the PC
  if (Serial.available()) {
    String line = Serial.readStringUntil('\n');
    line.trim();
    if (line == "FEED") {
      feedFish();
      Serial.println("FED");
    }
  }

  // Send readings
  if (millis() - lastSend >= SEND_INTERVAL) {
    lastSend = millis();
    float t = readTemperature();
    float w = readWaterLevel();
    float ph = readPH();
    Serial.printf("DATA,%.2f,%.2f,%.2f,%.3f\n", t, w, ph, phVoltage);
  }
}
