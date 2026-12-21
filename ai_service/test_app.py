"""Unit tests for the CampusPulse AI service (app.py)."""
import unittest

from app import app


class AIServiceTest(unittest.TestCase):
    def setUp(self):
        self.client = app.test_client()

    def post(self, path, body):
        response = self.client.post("/api/ai/" + path, json=body)
        self.assertEqual(response.status_code, 200)
        return response.get_json()

    # TC01: network words are classified as Wi-Fi
    def test_wifi_category(self):
        result = self.post("analyze", {"text": "The wifi is not working"})
        self.assertEqual(result["suggested_category"], "Wi-Fi")

    # TC02: transport words are classified as Transportation
    def test_transport_category(self):
        result = self.post("analyze", {"text": "The shuttle did not come"})
        self.assertEqual(result["suggested_category"], "Transportation")

    # TC03: urgent words give Critical priority
    def test_critical_priority(self):
        result = self.post("analyze", {"text": "URGENT: fire near the gate"})
        self.assertEqual(result["suggested_priority"], "Critical")
        self.assertEqual(result["sentiment"], "Urgent")

    # TC04: unhappy words give High priority
    def test_high_priority(self):
        result = self.post("analyze", {"text": "I am frustrated"})
        self.assertEqual(result["suggested_priority"], "High")
        self.assertEqual(result["sentiment"], "Frustrated")

    # TC05: empty input falls back to the defaults
    def test_empty_text(self):
        result = self.post("analyze", {})
        self.assertEqual(result["suggested_category"], "Academics")
        self.assertEqual(result["suggested_priority"], "Medium")
        self.assertEqual(result["sentiment"], "Neutral")

    # TC06: the draft reply mentions the ticket details
    def test_draft_reply(self):
        result = self.post("draft-reply", {
            "complaint_code": "CMP-1042", "room_code": "SAC302",
            "category": "Wi-Fi", "status": "Resolved"})
        for value in ("CMP-1042", "SAC302", "Wi-Fi", "Resolved"):
            self.assertIn(value, result["draft"])

    # TC07: chat answers a library question
    def test_chat_library(self):
        result = self.post("chat", {"message": "When is the library open?"})
        self.assertIn("8:00 AM", result["reply"])

    # TC08: chat gives help text for an unknown question
    def test_chat_unknown(self):
        result = self.post("chat", {"message": "hello"})
        self.assertIn("campus FAQs", result["reply"])

    # TC09: known defect. "ac" matches inside "back", so this goes to Library
    @unittest.expectedFailure
    def test_hostel_water_leak(self):
        result = self.post("analyze", {"text": "Water leak at the back of the hostel"})
        self.assertEqual(result["suggested_category"], "Hostel")

    # TC10: chat answers a Wi-Fi question
    def test_chat_wifi(self):
        result = self.post("chat", {"message": "wifi problem"})
        self.assertIn("room code", result["reply"])

    # TC11: chat answers a parking question
    def test_chat_parking(self):
        result = self.post("chat", {"message": "where is parking?"})
        self.assertIn("G1", result["reply"])


if __name__ == "__main__":
    unittest.main()
