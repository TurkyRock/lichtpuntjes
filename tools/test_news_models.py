import json
import unittest
from unittest.mock import Mock
from local_ai_worker import LocalWorker, SafeError

class NewsModels(unittest.TestCase):
    def test_translation_reaches_editor_as_hint(self):
        w = LocalWorker.__new__(LocalWorker)
        w.model, w.image, w.ollama = 'qwen3:8b', Mock(), 'http://localhost:11434'
        w.request = Mock(side_effect=[
            {'done': True, 'done_reason':'stop', 'message':{'content':'New park'}},
            {'done': True, 'message':{'content':'{"verdict":"ready"}'}}])
        job = dict(id=1,article_id=2,kind='news',model='qwen3.5:9b',system='test',
                   schema={'properties':{'verdict':{}}},data={'draft':{'nl':{'title':'Nieuw park'}}})
        self.assertEqual('ready',w.infer(job)['verdict'])
        first, last = [c.args[1] for c in w.request.call_args_list]
        self.assertEqual('translategemma:4b',first['model'])
        self.assertEqual('qwen3.5:9b',last['model'])
        self.assertEqual('New park',json.loads(last['messages'][1]['content'])['draft_en_hint'])
        self.assertNotIn('New park',str(w.image.note.call_args_list))
        with self.assertRaises(SafeError):
            w.infer(dict(job,kind='moment'))
