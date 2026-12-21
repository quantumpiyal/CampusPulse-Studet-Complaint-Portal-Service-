from flask import Flask, request, jsonify
from flask_cors import CORS

app = Flask(__name__)
CORS(app)

CATEGORY_KEYWORDS = {
    "Wi-Fi": ["wifi", "wi-fi", "internet", "network", "router", "slow", "disconnect"],
    "Academics": ["exam", "grade", "course", "faculty", "projector", "classroom", "lab"],
    "Library": ["library", "book", "quiet", "study", "ac", "desk"],
    "Hostel": ["hostel", "water", "dorm", "room", "electricity", "cleaning", "parking"],
    "Transportation": ["bus", "shuttle", "transport", "route", "driver", "late"]
}

@app.route("/api/ai/analyze", methods=["POST"])
def analyze_complaint():
    text = (request.json or {}).get("text", "").lower()
    
    # 1. Category classification
    category = "Academics"
    for cat, words in CATEGORY_KEYWORDS.items():
        if any(w in text for w in words):
            category = cat
            break

    # 2. Priority & Sentiment detection
    if any(w in text for w in ["urgent", "emergency", "fire", "outage", "broken", "immediately"]):
        priority, sentiment = "Critical", "Urgent"
    elif any(w in text for w in ["angry", "frustrated", "worst", "again", "still not"]):
        priority, sentiment = "High", "Frustrated"
    else:
        priority, sentiment = "Medium", "Neutral"

    return jsonify({
        "suggested_category": category,
        "suggested_priority": priority,
        "sentiment": sentiment
    })

@app.route("/api/ai/draft-reply", methods=["POST"])
def draft_reply():
    data = request.json or {}
    code = data.get("complaint_code", "CMP-0000")
    room = data.get("room_code", "campus")
    category = data.get("category", "service")
    status = data.get("status", "In Progress")

    draft = (
        f"Hello, thank you for reporting ticket #{code} regarding {category} at {room}. "
        f"Our team has updated the status to '{status}' and assigned a technician to resolve this promptly."
    )
    return jsonify({"draft": draft})

@app.route("/api/ai/chat", methods=["POST"])
def chat():
    msg = (request.json or {}).get("message", "").lower()
    if "library" in msg:
        reply = "The campus library is open from 8:00 AM to 9:00 PM (Saturday–Thursday)."
    elif "wifi" in msg or "wi-fi" in msg:
        reply = "For Wi-Fi issues in SAC or NAC, include your room code (e.g., SAC302) so IT Infrastructure can reset the nearest access point."
    elif "parking" in msg:
        reply = "Ground levels G1 and G2 in both SAC and NAC are reserved for Faculty Parking."
    else:
        reply = "You can ask me about campus FAQs (Library, Wi-Fi, Parking) or enter a Complaint ID (e.g., #CMP-1042) to check its status."
    return jsonify({"reply": reply})

if __name__ == "__main__":
    app.run(port=5000, debug=True)