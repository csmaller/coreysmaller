import React, { useState } from 'react';
import { Layout } from '../components/Layout';
import { BlogList } from '../components/blog';

type WordsView = 'volumes' | 'posts';

export const Blog: React.FC = () => {
  const [view, setView] = useState<WordsView>('volumes');

  return (
    <Layout>
      <section className="container section first">
        <div className="section-head">
          <h1 className="display section-title">Words</h1>
          <div className="words-switch" role="group" aria-label="Words">
            {(['volumes', 'posts'] as WordsView[]).map((choice) => (
              <button
                key={choice}
                type="button"
                aria-pressed={view === choice}
                onClick={() => setView(choice)}
              >
                {choice === 'volumes' ? 'Volumes' : 'Posts'}
              </button>
            ))}
          </div>
        </div>
        <BlogList view={view} />
      </section>
    </Layout>
  );
};