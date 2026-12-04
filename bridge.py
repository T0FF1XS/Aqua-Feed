# AquaFeed USB bridge
# Reads the ESP32 over USB and sends the data to the website on localhost.
# Needs: pip install pyserial requests
# Close the PlatformIO Serial Monitor first (only one program can use the port).

import time
import math
import serial
import requests

PORT = "COM7"
SERVER = "http://localhost/aquafeed/api"
TOKEN = "7555547fdef3056eb6f454ff851539248aeacf56a55240fd038b6eeb10284237"
DEVICE = "AquaFeeder-1"

HEADERS = {"Authorization": "Bearer " + TOKEN}


def post(name, data):
    """Send JSON to an API file and print the result."""
    try:
        r = requests.post(SERVER + "/" + name, json=data, headers=HEADERS, timeout=10)
        print(name, r.status_code, r.text)
    except Exception as e:
        print(name, "error:", e)


def send_reading(line):
    """Handle a line like: DATA,26.50,80.00,7.10,2.500"""
    parts = line.split(",")
    temp, water, ph = float(parts[1]), float(parts[2]), float(parts[3])
    print("temp", temp, "| water", water, "| pH", ph, "| pH voltage", parts[4])

    if temp == -999.0:
        print("Temperature sensor not working. Reading skipped.")
        return

    data = {"device_code": DEVICE, "temperature": temp}
    if 0 <= water <= 100:
        data["water_level"] = water
    if not math.isnan(ph) and 0 <= ph <= 14:
        data["ph_level"] = ph

    post("heartbeat.php", {"device_code": DEVICE})
    post("sensor_data.php", data)


def check_command(ser):
    """Ask the website for a feed command and run it."""
    try:
        r = requests.get(SERVER + "/command.php", params={"device_code": DEVICE},
                         headers=HEADERS, timeout=10)
        reply = r.json()
    except Exception as e:
        print("command error:", e)
        return

    if reply.get("command") != "feed":
        return

    print("Feed command received")
    ser.write(b"FEED\n")

    # Wait up to 5 seconds for the ESP32 to say FED
    status = "failed"
    end = time.time() + 5
    while time.time() < end:
        if ser.readline().decode(errors="ignore").strip() == "FED":
            status = "success"
            break

    post("ack.php", {"device_code": DEVICE, "command_id": reply["command_id"], "status": status})


ser = serial.Serial(PORT, 115200, timeout=0.5)
print("Connected to", PORT)

lastCheck = 0
while True:
    line = ser.readline().decode(errors="ignore").strip()
    if line.startswith("DATA,"):
        try:
            send_reading(line)
        except Exception as e:
            print("bad data line:", line, e)
    elif line:
        print("ESP32:", line)

    if time.time() - lastCheck >= 3:
        lastCheck = time.time()
        check_command(ser)
