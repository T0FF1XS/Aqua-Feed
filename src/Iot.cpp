<<<<<<< HEAD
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
=======
#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <HTTPClient.h>
#include <ESP32Servo.h>
#include <OneWire.h>
#include <DallasTemperature.h>
#include <esp_netif.h>
#include <lwip/ip4_addr.h>

// =============================================
// AQUAFEED - ESP32 SMART AQUARIUM SYSTEM
// NGROK HTTPS VERSION
// =============================================

// 1. WIFI SETTINGS
const char* WIFI_SSID = "Bogart";
const char* WIFI_PASSWORD = "pangetsimargo";

// 2. LOCAL LAN PHP API SETTINGS
// The ESP32 reaches the dashboard directly over HTTP on the same Wi-Fi,
// avoiding the ngrok TLS/DNS failure seen on this network.
const char* SENSOR_API =
  "http://192.168.1.19/aquafeed/api/sensor_data.php";

const char* COMMAND_API =
  "http://192.168.1.19/aquafeed/api/command.php";

// Must match the API token configured in your PHP files
const char* API_TOKEN = "7555547fdef3056eb6f454ff851539248aeacf56a55240fd038b6eeb10284237";

// Must match a device registered on the Devices page (3-50 letters, numbers, - or _)
const char* DEVICE_CODE = "AquaFeeder-1";

const char* ACK_API =
  "http://192.168.1.19/aquafeed/api/ack.php";

const char* HEARTBEAT_API =
  "http://192.168.1.19/aquafeed/api/heartbeat.php";

void ackCommand(long commandId, const char* result);
void sendHeartbeat();

// 3. ESP32 PIN ASSIGNMENTS
#define SERVO_PIN 18

#define TRIG_PIN 25
#define ECHO_PIN 26

#define TEMP_PIN 4
#define PH_PIN 34

// 4. SENSOR OBJECTS
Servo feederServo;

OneWire oneWire(TEMP_PIN);
DallasTemperature tempSensor(&oneWire);

// 5. WATER LEVEL CALIBRATION
float EMPTY_DISTANCE_CM = 30.0;
float FULL_DISTANCE_CM = 5.0;

// 6. PH CALIBRATION
// Replace with values from your calibrated pH module
float PH7_VOLTAGE = 2.50;
float PH4_VOLTAGE = 3.00;

// 7. FEEDER SETTINGS
int SERVO_CLOSED_ANGLE = 0;
int SERVO_OPEN_ANGLE = 90;

// 8. TIMING SETTINGS
unsigned long lastSensorSend = 0;
unsigned long lastCommandCheck = 0;

const unsigned long SENSOR_INTERVAL = 10000;
const unsigned long COMMAND_INTERVAL = 3000;

// =============================================
// WIFI CONNECTION
// =============================================

bool configurePublicDns() {

  esp_netif_t* network = esp_netif_get_handle_from_ifkey("WIFI_STA_DEF");
  if (network == nullptr) {
    Serial.println("Unable to find WiFi interface; DNS fallback was not configured.");
    return false;
  }

  esp_netif_dns_info_t dns = {};
  dns.ip.type = ESP_IPADDR_TYPE_V4;
  IP4_ADDR(&dns.ip.u_addr.ip4, 1, 1, 1, 1);

  esp_err_t result = esp_netif_set_dns_info(network, ESP_NETIF_DNS_MAIN, &dns);
  if (result != ESP_OK) {
    Serial.printf("Unable to configure primary DNS (error %d).\n", result);
    return false;
  }

  IP4_ADDR(&dns.ip.u_addr.ip4, 8, 8, 8, 8);
  result = esp_netif_set_dns_info(network, ESP_NETIF_DNS_BACKUP, &dns);
  if (result != ESP_OK) {
    Serial.printf("Unable to configure backup DNS (error %d).\n", result);
    return false;
  }

  Serial.println("Configured public primary and backup DNS servers.");
  return true;
}

void connectWiFi() {

  Serial.println();
  Serial.print("Connecting to WiFi: ");
  Serial.println(WIFI_SSID);

  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

  int attempts = 0;

  while (WiFi.status() != WL_CONNECTED && attempts < 30) {

    delay(500);
    Serial.print(".");
    attempts++;
  }

  if (WiFi.status() == WL_CONNECTED) {

    Serial.println();
    Serial.println("WiFi Connected!");

    // Use the router's DNS; forcing public DNS broke ngrok resolution on this network.
    // configurePublicDns();

    Serial.print("ESP32 IP Address: ");
    Serial.println(WiFi.localIP());

    Serial.print("Signal Strength: ");
    Serial.print(WiFi.RSSI());
    Serial.println(" dBm");

  } else {

    Serial.println();
    Serial.println("WiFi connection failed!");
  }
}

// =============================================
// TEMPERATURE SENSOR
// =============================================

float readTemperature() {

  tempSensor.requestTemperatures();

  float temperature = tempSensor.getTempCByIndex(0);

  if (temperature == DEVICE_DISCONNECTED_C) {

    Serial.println("Temperature sensor error!");
    return -999.0;
  }

  return temperature;
}

// =============================================
// WATER DISTANCE SENSOR
// =============================================

float readDistance() {

  digitalWrite(TRIG_PIN, LOW);
  delayMicroseconds(3);

  digitalWrite(TRIG_PIN, HIGH);
  delayMicroseconds(10);

  digitalWrite(TRIG_PIN, LOW);

  unsigned long duration =
    pulseIn(ECHO_PIN, HIGH, 30000);

  if (duration == 0) {

    Serial.println("Water level sensor timeout!");
    return -1.0;
  }

  float distance = duration * 0.0343 / 2.0;

  return distance;
}

// =============================================
// WATER LEVEL PERCENTAGE
// =============================================

float readWaterLevel() {

  float distance = readDistance();

  if (distance < 0) {
    return -1.0;
  }

  float percentage =
    ((EMPTY_DISTANCE_CM - distance) /
    (EMPTY_DISTANCE_CM - FULL_DISTANCE_CM)) * 100.0;

  percentage = constrain(percentage, 0.0, 100.0);

  return percentage;
}

// =============================================
// PH SENSOR
// =============================================

float readPH() {

  long total = 0;

  for (int i = 0; i < 20; i++) {

    total += analogReadMilliVolts(PH_PIN);
    delay(10);
  }

  float voltage = (total / 20.0) / 1000.0;

  float ph =
    7.0 + ((voltage - PH7_VOLTAGE) *
    (4.0 - 7.0) /
    (PH4_VOLTAGE - PH7_VOLTAGE));

  Serial.print("pH Sensor Voltage: ");
  Serial.println(voltage, 3);

  return ph;
}

// =============================================
// AUTOMATIC FISH FEEDER
// =============================================

void feedFish() {

  Serial.println();
  Serial.println("Feeding fish...");

  feederServo.write(SERVO_OPEN_ANGLE);

  delay(1000);

  feederServo.write(SERVO_CLOSED_ANGLE);

  delay(500);

  Serial.println("Feeding completed!");
}

// =============================================
// LIGHTWEIGHT JSON HELPERS (no extra libraries)
// =============================================

bool jsonStringEquals(const String& json, const char* key, const char* expected) {

  String needle = String("\"") + key + "\":";
  int start = json.indexOf(needle);
  if (start < 0) return false;

  start += needle.length();
  while (start < json.length() && json.charAt(start) == ' ') start++;
  if (start >= json.length() || json.charAt(start) != '"') return false;

  start++;
  int end = json.indexOf('"', start);
  if (end < 0) return false;

  return json.substring(start, end) == expected;
}

long jsonLongValue(const String& json, const char* key) {

  String needle = String("\"") + key + "\":";
  int start = json.indexOf(needle);
  if (start < 0) return -1;

  start += needle.length();
  while (start < json.length() && json.charAt(start) == ' ') start++;

  int end = start;
  while (end < json.length() && isDigit(json.charAt(end))) end++;
  if (end == start) return -1;

  return json.substring(start, end).toInt();
}

bool validDeviceCode(const char* code) {

  size_t len = strlen(code);
  if (len < 3 || len > 50) return false;

  for (size_t i = 0; i < len; i++) {
    char c = code[i];
    if (!isalnum((unsigned char)c) && c != '-' && c != '_') return false;
  }

  return true;
}

void sendHeartbeat() {

  if (WiFi.status() != WL_CONNECTED || !validDeviceCode(DEVICE_CODE)) {
    return;
  }

  WiFiClient client;

  HTTPClient http;
  http.setTimeout(15000);

  if (!http.begin(client, HEARTBEAT_API)) {
    Serial.println("Unable to start heartbeat connection!");
    return;
  }

  http.addHeader("Content-Type", "application/json");
  String authHeader = String("Bearer ") + API_TOKEN;
  http.addHeader("Authorization", authHeader);
  http.addHeader("ngrok-skip-browser-warning", "true");

  String json = String("{\"device_code\":\"") + DEVICE_CODE + "\"}";

  int responseCode = http.POST(json);

  Serial.print("Heartbeat HTTP Response: ");
  Serial.println(responseCode);

  if (responseCode > 0) {
    Serial.println(http.getString());
  } else {
    Serial.print("Heartbeat Error: ");
    Serial.println(http.errorToString(responseCode));
  }

  http.end();
}

// =============================================
// SEND SENSOR DATA THROUGH NGROK
// =============================================

void sendSensorData(
  float temperature,
  float waterLevel,
  float ph
) {

  if (WiFi.status() != WL_CONNECTED) {

    Serial.println("WiFi disconnected!");
    return;
  }

  if (!validDeviceCode(DEVICE_CODE)) {
    Serial.println("Invalid DEVICE_CODE. Update the firmware setting.");
    return;
  }

  if (temperature == -999.0 || waterLevel < 0) {

    Serial.println("Temperature or water level sensor not working. Reading not sent.");
    return;
  }

  bool phValid = isfinite(ph) && ph >= 0.0 && ph <= 14.0;

  WiFiClient client;

  HTTPClient http;

  http.setTimeout(15000);

  Serial.println();
  Serial.println("Connecting to AquaFeed Sensor API...");

  if (!http.begin(client, SENSOR_API)) {

    Serial.println("Unable to start HTTPS connection!");
    return;
  }

  http.addHeader("Content-Type", "application/json");
  String authHeader = String("Bearer ") + API_TOKEN;
  http.addHeader("Authorization", authHeader);
  http.addHeader("ngrok-skip-browser-warning", "true");

  String json = "{";

  json += String("\"device_code\":\"") + DEVICE_CODE + "\"";
  json += ",\"temperature\":" + String(temperature, 2);
  json += ",\"water_level\":" + String(waterLevel, 2);
  if (phValid) {
    json += ",\"ph_level\":" + String(ph, 2);
  }

  json += "}";

  Serial.println("Sending sensor data:");
  Serial.println(json);

  int responseCode = http.POST(json);

  Serial.print("Sensor API HTTP Response: ");
  Serial.println(responseCode);

  if (responseCode > 0) {

    String response = http.getString();

    Serial.println("Server Response:");
    Serial.println(response);

  } else {

    Serial.print("HTTP Error: ");
    Serial.println(http.errorToString(responseCode));
  }

  http.end();
}

// =============================================
// CHECK WEBSITE FEEDING COMMAND
// =============================================

void checkFeedingCommand() {

  if (WiFi.status() != WL_CONNECTED) {

    Serial.println("WiFi disconnected. Cannot check command.");
    return;
  }

  if (!validDeviceCode(DEVICE_CODE)) {
    Serial.println("Invalid DEVICE_CODE. Update the firmware setting.");
    return;
  }

  String commandUrl = String(COMMAND_API) + "?device_code=" + DEVICE_CODE;

  WiFiClient client;

  HTTPClient http;

  http.setTimeout(10000);

  if (!http.begin(client, commandUrl)) {

    Serial.println("Unable to start Command API connection!");
    return;
  }

  String authHeader = String("Bearer ") + API_TOKEN;
  http.addHeader("Authorization", authHeader);
  http.addHeader("ngrok-skip-browser-warning", "true");

  int responseCode = http.GET();

  if (responseCode == HTTP_CODE_OK) {

    String response = http.getString();

    Serial.print("Website Command: ");
    Serial.println(response);

    if (jsonStringEquals(response, "command", "feed")) {

      long commandId = jsonLongValue(response, "command_id");
      feedFish();
      ackCommand(commandId, "success");

    }

  } else {

    Serial.print("Command API Error: ");
    Serial.println(responseCode);

    if (responseCode > 0) {

      Serial.println(http.getString());
    }
  }

  http.end();
}

// =============================================
// ACKNOWLEDGE EXECUTED COMMAND
// =============================================

void ackCommand(long commandId, const char* result) {

  if (commandId < 1 || WiFi.status() != WL_CONNECTED) {
    Serial.println("Command has no valid ID or WiFi is offline; skipping acknowledgement.");
    return;
  }

  WiFiClient client;

  HTTPClient http;

  http.setTimeout(10000);

  if (!http.begin(client, ACK_API)) {
    Serial.println("Unable to start acknowledgement connection!");
    return;
  }

  http.addHeader("Content-Type", "application/json");
  String authHeader = String("Bearer ") + API_TOKEN;
  http.addHeader("Authorization", authHeader);
  http.addHeader("ngrok-skip-browser-warning", "true");

  String json = String("{\"device_code\":\"") + DEVICE_CODE +
                "\",\"command_id\":" + String(commandId) +
                ",\"status\":\"" + String(result) + "\"}";

  int responseCode = http.POST(json);

  Serial.print("Command acknowledgement HTTP response: ");
  Serial.println(responseCode);

  if (responseCode > 0) {
    Serial.println(http.getString());
  }

  http.end();
}

// =============================================
// SETUP
// =============================================

void setup() {

  Serial.begin(115200);

  delay(1000);

  Serial.println();
  Serial.println("================================");
  Serial.println("   AQUAFEED SMART AQUARIUM");
  Serial.println("   ESP32 NGROK CONNECTION");
  Serial.println("================================");

  // Ultrasonic sensor pins
  pinMode(TRIG_PIN, OUTPUT);
  pinMode(ECHO_PIN, INPUT);

  // pH ADC configuration
  analogReadResolution(12);
  analogSetPinAttenuation(PH_PIN, ADC_11db);

  // Initialize temperature sensor
  tempSensor.begin();

  // Initialize servo
  feederServo.setPeriodHertz(50);

  feederServo.attach(SERVO_PIN, 500, 2400);

  feederServo.write(SERVO_CLOSED_ANGLE);

  Serial.println("Sensors initialized.");
  Serial.println("Servo initialized.");

  // Connect WiFi
  connectWiFi();

  Serial.println();
  Serial.println("AquaFeed system is ready!");
}

// =============================================
// MAIN LOOP
// =============================================

void loop() {

  // Reconnect WiFi if disconnected
  if (WiFi.status() != WL_CONNECTED) {

    Serial.println("Reconnecting to WiFi...");
    connectWiFi();

    if (WiFi.status() != WL_CONNECTED) {
      delay(1000);
      return;
    }
  }

  unsigned long currentTime = millis();

  // -----------------------------------------
  // SEND SENSOR DATA EVERY 10 SECONDS
  // -----------------------------------------

  if (currentTime - lastSensorSend >= SENSOR_INTERVAL) {

    lastSensorSend = currentTime;

    float temperature = readTemperature();

    float waterLevel = readWaterLevel();

    float ph = readPH();

    Serial.println();
    Serial.println("========== AQUARIUM READINGS ==========");

    Serial.print("Temperature: ");
    Serial.print(temperature);
    Serial.println(" C");

    Serial.print("Water Level: ");
    Serial.print(waterLevel);
    Serial.println(" %");

    Serial.print("pH Level: ");
    Serial.println(ph);

    Serial.println("=======================================");

    sendHeartbeat();

    sendSensorData(
      temperature,
      waterLevel,
      ph
    );
  }

  // -----------------------------------------
  // CHECK FEEDING COMMAND EVERY 3 SECONDS
  // -----------------------------------------

  if (currentTime - lastCommandCheck >= COMMAND_INTERVAL) {

    lastCommandCheck = currentTime;

    checkFeedingCommand();
  }

  delay(10);
>>>>>>> ac23a01fe795d67f3bd671e9e7d93db5066f1d06
}
