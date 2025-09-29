<?php

class Assessment
{
    public function modelResponse(Request $request)
    {
        $req = $request->all();
        $information_id = $req["information_id"];
        $model_id = $req["model_id"];
        //////
        $abjad = ["الف", "ب", "ج", "د", "ه", "و", "ز", "ح", "ط", "ی", "ک", "ل", "م", "ن", "س", "ع", "ف", "ص", "ق", "ر", "ش", "ت", "ث", "خ", "ذ", "ض", "ظ", "غ", "گ", "چ", "پ", "ژ"];
        $information = Information::where("id", $information_id)->get()->first();
        $prompt = $information->prompt;
        $question = $information->question;
        $answer_type = $information->answer_type;
        /////
        if ($answer_type == 1) {
            $answer = $information->answer;
            $text = $prompt . "\n" . $question;
        } else if ($answer_type == 2) {
            $answer = $information->answer;
            $text = $prompt . "\n" . $question;
        } else if ($answer_type == 3) {
            $answers = $information->answer;
            $text = $prompt . "\n" . $question . "\n";
            foreach ($answers as $index => $item) {
                if ($item != "" || $item != null) {
                    $answer = $abjad[$index] . ") " . $item . "\n";
                    $text = $text . $answer;
                }
            }
        }

        $model = ModelName::where('id', $model_id)->get()->first();
        $model_name = $model->title;
        $model_group = $model->type;
        $user = Auth::user();
        $client = new Client();


        if ($model_group == 1) {
            $api_key = $user->api_key;
            $response = $client->request('POST', 'https://sbu-saba-api-llm.runflare.run/chat', [
                'json' => [
                    'api_key' => $api_key,
                    'model_name' => $model_name,
                    'prompt' => $text,
                ]
            ]);
        } else if ($model_group == 2) {
            $api_key = $user->api_key2;
            $response = $client->request('POST', 'https://openrouter.ai/api/v1/chat/completions', [
                'headers' => [
                    'Authorization' => "Bearer $api_key",
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    "model" => $model_name,
                    "messages" => [
                        [
                            "role" => "user",
                            "content" => $text
                        ]
                    ]
                ]
            ]);
        }

        $body = $response->getBody()->getContents();
        $body2 = json_decode($body, TRUE);

        $response = (array) $body2;
        $response = $response['choices'][0]['message']['content'];

        if ($answer_type != 3) {
            $autoresult_assessment_id = null;
        } else {

            $trim_response = $this->removeBeforeMarker($response);
            $ok = 2;
            $abjad = ["الف", "ب", "ج", "د", "ه", "و", "ز", "ح", "ط", "ی", "ک", "ل", "م", "ن", "س", "ع", "ف", "ص", "ق", "ر", "ش", "ت", "ث", "خ", "ذ", "ض", "ظ", "غ", "گ", "چ", "پ", "ژ"];

            $all_answers = $information['answer'];
            $all_answers = array_map(function ($item) {
                $item = $this->removeBeforeMarker($item);
                return trim($item, '"');
            }, $all_answers);

            $answer = $all_answers[$information->true_answer - 1];
            $answer = $this->removeBeforeMarker($answer);
            $gozine = $this->extractLetter($response);
            if ($gozine == "هـ") {
                $gozine = "ه";
            }
            if ($gozine == "آ") {
                $gozine = "الف";
            }
            $true_answer = $abjad[$information->true_answer - 1];


            $gozineha = ["الف", "ب", "ج", "د", "هـ", "ه", "الف)", "ب)", "ج)", "د)", "ه)", "هـ)"];
            if ((in_array(trim($response), $gozineha) || in_array($trim_response, $gozineha)) && $trim_response == $true_answer) {
                $ok = 1;
            } else if ((in_array(trim($response), $gozineha) || in_array($trim_response, $gozineha)) && $trim_response != $true_answer) {
                $ok = 2;
            } else if ($trim_response == $answer && ($gozine == $true_answer || $gozine == null)) {
                $ok = 1;
            } else if ($trim_response != $answer && in_array($trim_response, $all_answers)) {
                $ok = 2;
            } else if ($trim_response == $answer && ($gozine != $true_answer)) {
                $ok = 4;
            } else if ($trim_response != $answer && !in_array($trim_response, $all_answers)) {
                $ok = 6;
            }

            $autoresult_assessment_id = $ok;
        }

        return response()->json(
            [
                'model_id' => $model_id,
                'data' => json_decode($body),
                'answers' => $information->answer,
                "true_answer" => $information->true_answer,
                "autoresult_assessment_id" => $autoresult_assessment_id
            ]
        );
    }

    function removeBeforeMarker($input)
    {

        $input = convertArabicToEnglish($input);
        $input = convertPersianToEnglish($input);
        $input = str_replace('"', '', trim($input));

        $input = preg_replace('/.*[الفبجدزهـهوی]\s*[:)]\s*(.*)/u', '$1', $input);

        $input = preg_replace('/\s+|\x{200C}/u', '', $input);

        $input = trim(preg_replace('/^[#*]+|[#*]+$/', '', $input));
        $input = rtrim($input, '.');
        $prefixes = ['گزینهصحیح:', 'cevap:', 'Cevap:', 'گزینه:', 'پاسخ:', 'پاسخصحیح:', 'جواب:', 'جوابصحیح:', 'پاسخنهایی:', 'گزینه‌ی', 'جوابصحیح', 'محتوىگزینه', 'answer:', "گزینه‌ی (", 'گزینه'];
        $input = trim($input, ":");
        $input = trim(preg_replace('/^[#*]+|[#*]+$/', '', $input));
        foreach ($prefixes as $prefix) {
            if (strpos($input, $prefix) === 0) {
                $input = trim(substr($input, strlen($prefix)));
            }
        }

        return $input;
    }

    function extractLetter($sentence)
    {

        $sentence = convertArabicToEnglish($sentence);
        $sentence = convertPersianToEnglish($sentence);
        $sentence = str_replace('"', '', trim($sentence));
        $sentence = preg_replace('/\s+|\x{200C}/u', '', $sentence);
        $sentence = trim(preg_replace('/^[#*]+|[#*]+$/', '', $sentence));
        $prefixes = ['گزینهصحیح:', 'cevap:', 'Cevap:', 'گزینه:', 'پاسخ:', 'پاسخصحیح:', 'جواب:', 'جوابصحیح:', 'پاسخنهایی:', 'گزینه‌ی', 'جوابصحیح', 'محتوىگزینه', 'answer:', "گزینه‌ی (", 'گزینه'];
        foreach ($prefixes as $prefix) {
            if (strpos($sentence, $prefix) === 0) {
                $sentence = trim(substr($sentence, strlen($prefix)));
            }
        }
        $sentence = trim($sentence, ":");
        $sentence = trim(preg_replace('/^[#*]+|[#*]+$/', '', $sentence));
        $pattern = '/\b(?:ز|هـ|ه|ی|و|الف|ب|ج|د)\b/u';

        if (preg_match($pattern, $sentence, $matches)) {
            return trim($matches[0]);
        } else {
            return null;
        }
    }
}
